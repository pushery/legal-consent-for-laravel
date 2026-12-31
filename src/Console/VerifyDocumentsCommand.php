<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;
use Pushery\LegalConsent\Content\AcceptanceWording;
use Pushery\LegalConsent\Content\Drivers\DraftDocumentSource;
use Pushery\LegalConsent\Content\RenderPipeline;
use Pushery\LegalConsent\Enums\NoticeMode;
use Pushery\LegalConsent\Models\LegalDocument;
use Pushery\LegalConsent\Models\Scopes\TenantScope;
use Pushery\LegalConsent\Support\DocumentMatrix;
use Pushery\LegalConsent\Support\LegalDocumentPublisher;
use Pushery\LegalConsent\Support\ReadsSwitches;
use Pushery\LegalConsent\Support\TenantContext;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Verify the published documents themselves — the companion to `legal-consent:verify-ledger`
 * (which verifies the consent chain). Read-only: it never mutates a row, because a published row
 * is frozen proof and a "repair" would be exactly the tampering the guard exists to prevent.
 *
 * Five checks:
 *
 * 1. Integrity (hard error) — every active row's stored `content` is re-hashed and compared to its
 *    stored `content_hash`. A mismatch means the two disagree: the row cannot prove what it claims.
 * 2. Notice-mode divergence (hard error) — a (key, major) whose active rows carry different notice
 *    modes across locales. Acceptance is identity-keyed (key + major), so a bound-by-silence
 *    DeemedAccepted holding of one locale would satisfy another locale's hard ActiveReconsent gate.
 *    A locale `legal-consent.locales` no longer names counts only where a listed one carries a mode
 *    that asks for agreement and it carries another one, which is what the publisher refuses.
 *    Legacy data can carry this because the publisher classified per (key, locale). It is reported
 *    rather than repaired: the fix is publishing a new, consistent version — never editing frozen
 *    proof.
 * 3. Wording locale (advisory) — a row whose `ui_wording` is verbatim another locale's canned
 *    acceptance sentence. Before v0.4.0 the pipeline resolved the wording against the ambient app
 *    locale, so a `de` document could freeze the English sentence, which then flowed into every
 *    consent row's `ui_wording_snapshot`. Those rows are append-only and unfixable — surfaced so an
 *    operator knows, never touched.
 * 4. Placeholder (advisory, or a hard error with `--placeholders-fail`) — an active row on version
 *    0.0.0, or whose content, title or acceptance sentence carries a marker from
 *    `legal-consent.placeholder_markers`, was released before its real text was written, and
 *    subjects are asked to agree to it. A warning by default, because a version frozen on 0.0.0 by
 *    an earlier release path stays in the table either way; a release check that must not ship a
 *    placeholder asks for the failure. Fixed, like the others, by publishing a new version.
 * 5. Unreleased draft (advisory, or a hard error with `--placeholders-fail`) — a document on the
 *    draft store with no active version in a configured locale. Its page shows the file the
 *    package ships under `resources/legal` until the first release, which a reader cannot tell
 *    from a released text, so it counts like a placeholder. A document whose source is a file
 *    is never reported here: the file is its text. Fixed by releasing the draft.
 *
 * The walk pages through the active rows by id, so it holds one page of rendered text at a time
 * however many tenants, documents and locales the installation has. The notice-mode check keeps
 * only the tenant, key, major, locale and mode of each row it has passed.
 */
#[AsCommand(name: 'legal-consent:verify-documents')]
final class VerifyDocumentsCommand extends Command
{
    use ReadsSwitches;

    /** Active versions read per page. A version carries its rendered text, so this bounds the walk's memory. */
    private const int PAGE = 50;

    protected $signature = 'legal-consent:verify-documents
                            {--placeholders-fail : Count a placeholder in an active version, or a draft never released, as a failure, not as a warning}';

    protected $description = 'Verify published legal documents: content integrity, notice-mode consistency, wording locale, placeholders, unreleased drafts.';

    public function handle(RenderPipeline $pipeline): int
    {
        DB::disableQueryLog();

        /** @var list<string> $failures */
        $failures = [];
        /** @var list<string> $advisories */
        $advisories = [];
        /** @var array<string, array{identity: string, tenant: string, modes: array<string, list<string>>}> $noticeModes */
        $noticeModes = [];
        $walked = 0;

        foreach ($this->activeVersions() as $document) {
            $walked++;
            $this->foldNoticeMode($noticeModes, $document);

            if ($pipeline->hashOf($document->content) !== $document->content_hash) {
                $failures[] = $this->versionLabel($document).': stored content does not match its content_hash — the row cannot prove the text it carries.';
            }

            $foreign = $this->foreignWordingLocale($document);

            if ($foreign !== null) {
                $advisories[] = $this->versionLabel($document).": ui_wording is the '{$foreign}' acceptance sentence, not '{$document->locale}' — published before the wording locale fix; the row and its consent snapshots are frozen and cannot be corrected. Publish a new version to move forward.";
            }

            $placeholder = $this->placeholderIn($document);

            if ($placeholder !== null) {
                $finding = $this->versionLabel($document).": {$placeholder}, so subjects are asked to agree to a placeholder. Publish the real text as a new version.";

                if ($this->option('placeholders-fail') === true) {
                    $failures[] = $finding;
                } else {
                    $advisories[] = $finding;
                }
            }
        }

        foreach ($this->divergentNoticeModes($noticeModes) as $divergence) {
            $failures[] = $divergence;
        }

        foreach ($this->unreleasedDrafts() as $unreleased) {
            if ($this->option('placeholders-fail') === true) {
                $failures[] = $unreleased;
            } else {
                $advisories[] = $unreleased;
            }
        }

        foreach ($advisories as $advisory) {
            $this->warn(OutputFormatter::escape($advisory));
        }

        if ($failures === []) {
            $this->info(OutputFormatter::escape("Documents verified: {$walked} active version(s) intact and consistent."));

            return self::SUCCESS;
        }

        $this->error(sprintf('Document verification FAILED: %d problem(s) across %d active version(s).', count($failures), $walked));

        foreach ($failures as $failure) {
            $this->line(OutputFormatter::escape("  • {$failure}"));
        }

        return self::FAILURE;
    }

    /**
     * Every tenant's active versions, one page at a time in id order. Paging after the last id
     * seen, rather than by offset, means a version published while the walk runs cannot shift a
     * page and hide a row that was active all along.
     *
     * @return LazyCollection<int, LegalDocument>
     */
    private function activeVersions(): LazyCollection
    {
        return LegalDocument::model()::query()
            ->withoutGlobalScope(TenantScope::class) // audit every tenant's documents
            ->where('is_active', true)
            ->lazyById(self::PAGE);
    }

    /**
     * Each document on the draft store that has no active version in a configured locale, in any
     * tenant, as a finding naming its key and locale.
     *
     * @return list<string>
     */
    private function unreleasedDrafts(): array
    {
        $findings = [];

        foreach (DocumentMatrix::keys() as $key) {
            if (! $this->onTheDraftStore($key)) {
                continue;
            }

            foreach (DocumentMatrix::locales() as $locale) {
                $released = LegalDocument::model()::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('is_active', true)
                    ->where('key', $key)
                    ->where('locale', $locale)
                    ->exists();

                if (! $released) {
                    $findings[] = "'{$key}' ({$locale}) is on the draft store and has no published version yet, so its page shows the file it ships with until the draft is released.";
                }
            }
        }

        return $findings;
    }

    /**
     * Whether the document takes its text from the draft store. A document whose source does not
     * resolve is reported where it is used, by the publisher and the draft pre-flight, not here.
     */
    private function onTheDraftStore(string $key): bool
    {
        try {
            return app(LegalDocumentPublisher::class)->sourceFor($key) instanceof DraftDocumentSource;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * The locale whose canned acceptance sentence this row's ui_wording matches verbatim, when
     * that is not the row's own locale. Null when the wording is this locale's sentence or a
     * custom one the source supplied (which is legitimate and must not be flagged).
     */
    private function foreignWordingLocale(LegalDocument $document): ?string
    {
        if ($document->ui_wording === $this->cannedWording($document->key, $document->locale)) {
            return null;
        }

        foreach (DocumentMatrix::locales() as $locale) {
            if ($locale !== $document->locale && $document->ui_wording === $this->cannedWording($document->key, $locale)) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * What makes this row a placeholder, or null when nothing does: version 0.0.0, or a configured
     * marker in the text a subject reads, which is the content, the title and the acceptance
     * sentence.
     */
    private function placeholderIn(LegalDocument $document): ?string
    {
        if ($document->version === '0.0.0') {
            return 'it stands on version 0.0.0';
        }

        $texts = ['content' => $document->content, 'title' => $document->title, 'ui_wording' => $document->ui_wording];

        foreach ($this->placeholderMarkers() as $marker) {
            foreach ($texts as $field => $text) {
                if ($text !== null && str_contains($text, $marker)) {
                    return "its {$field} carries the placeholder marker '{$marker}'";
                }
            }
        }

        return null;
    }

    /** @return list<string> */
    private function placeholderMarkers(): array
    {
        $markers = config('legal-consent.placeholder_markers', ['LEGAL-PLACEHOLDER']);

        // An empty marker would be found in every text, so it is never one.
        return is_array($markers)
            ? array_values(array_filter(array_filter($markers, is_string(...)), static fn (string $marker): bool => $marker !== ''))
            : [];
    }

    private function cannedWording(string $key, string $locale): ?string
    {
        // In the locale's own language only. With the application's fallback locale in the
        // lookup, every locale without lines of its own answered with the fallback's sentence,
        // and this check could not tell a wording in the wrong language from the right one.
        return AcceptanceWording::for($key, $locale);
    }

    /**
     * A (key, major) is one change: every locale's active row for it must carry the same notice
     * mode, or a weaker-proof acceptance in one language satisfies a stronger requirement in
     * another.
     *
     * The listed languages are compared with each other. A dropped one (`legal-consent.locales` no
     * longer names it) is compared only with a listed mode that asks for agreement, and left out beside
     * a silent or informing one, which the publisher allows. Dropped ones are not compared with each
     * other. So a dropped language still carrying a silent-binding version from before this check goes
     * unreported beside a major that opened with an active agreement, as the active rows cannot tell it.
     *
     * Per tenant, because each tenant publishes its own versions: the same major in two tenants is
     * two changes, and their modes have nothing to agree on.
     *
     * @param  array<string, array{identity: string, tenant: string, modes: array<string, list<string>>}>  $groups
     * @return list<string>
     */
    private function divergentNoticeModes(array $groups): array
    {
        $listed = DocumentMatrix::locales();
        $divergences = [];

        foreach ($groups as ['identity' => $identity, 'tenant' => $tenant, 'modes' => $byMode]) {
            $compared = [];

            foreach ($byMode as $mode => $locales) {
                $here = array_values(array_intersect($locales, $listed));

                if ($here !== []) {
                    $compared[$mode] = $here;
                }
            }

            $asking = array_values(array_filter(
                array_keys($compared),
                static fn (string $mode): bool => NoticeMode::from($mode)->asksForAgreement(),
            ));
            $unreached = [];

            foreach ($byMode as $mode => $locales) {
                $gone = array_values(array_diff($locales, $listed));

                if ($gone !== [] && $asking !== [] && $asking !== [$mode]) {
                    $compared[$mode] = [...$compared[$mode] ?? [], ...$gone];
                    $unreached = [...$unreached, ...$gone];
                }
            }

            if (count($compared) < 2) {
                continue;
            }

            $detail = [];

            foreach ($compared as $mode => $locales) {
                $detail[] = $mode.' ('.implode(', ', $locales).')';
            }

            $named = $tenant === '' ? "'{$identity}'" : "'{$identity}' (tenant {$tenant})";

            // No publish reaches a dropped language, so "one mode for every locale" is not open there.
            $remedy = $unreached === []
                ? 'Publish a new version with one mode for every locale.'
                : "No publish reaches a language legal-consent.locales no longer names ('".implode("', '", $unreached)."'): publish the next major version, which asks for an active re-consent.";

            $divergences[] = "{$named} carries different notice modes across locales: ".implode(' vs ', $detail)
                .". Acceptance is identity-keyed, so one locale's weaker-proof acceptance would satisfy another's gate. {$remedy}";
        }

        return $divergences;
    }

    /**
     * Files the row's locale under its tenant, its (key, major) and its notice mode, which is all
     * {@see divergentNoticeModes()} reads, so the check needs none of the rows the walk has passed.
     *
     * @param  array<string, array{identity: string, tenant: string, modes: array<string, list<string>>}>  $groups
     */
    private function foldNoticeMode(array &$groups, LegalDocument $document): void
    {
        $tenant = $this->tenantOf($document);
        $identity = "{$document->key}@{$document->major_version}";
        $group = $tenant."\0".$identity;

        $groups[$group] ??= ['identity' => $identity, 'tenant' => $tenant, 'modes' => []];
        $groups[$group]['modes'][$document->noticeMode()->value][] = $document->locale;
    }

    /**
     * How a finding names a version: key, locale and version, and the tenant when the row has one,
     * because the command reads every tenant's documents at once.
     */
    private function versionLabel(LegalDocument $document): string
    {
        $tenant = $this->tenantOf($document);
        $where = $tenant === '' ? $document->locale : "{$document->locale}, tenant {$tenant}";

        return "'{$document->key}' ({$where}) v{$document->version}";
    }

    /** The row's tenant, or '' for the shared bucket, as PublishedDocument narrows it. */
    private function tenantOf(LegalDocument $document): string
    {
        $tenant = $document->getAttribute(TenantContext::COLUMN);

        return is_string($tenant) || is_int($tenant) ? (string) $tenant : '';
    }
}
