<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pushery\LegalConsent\Enums\ConsentAction;
use Pushery\LegalConsent\Enums\NoticeMode;
use Pushery\LegalConsent\Models\LegalConsent;
use Pushery\LegalConsent\Models\LegalDocument;

/**
 * Decides whether silence binds a single subject when a deemed-consent objection window closes.
 *
 * Extracted from the sweep because this is the one judgment in the package that creates consent
 * out of inaction (§ 308 Nr. 5 BGB) — it deserves to be readable and testable on its own rather
 * than buried in a streaming loop where its branches are only reachable under real concurrency.
 */
final class DeemedAcceptanceDecision
{
    /**
     * @param  LegalConsent|null  $latest  what {@see latestThatCounts()} answers for the subject, read live
     *                                     (not from the sweep's ledger snapshot)
     */
    public function shouldDeem(?LegalConsent $latest, LegalDocument $version, bool $noticeProved): bool
    {
        // § 308 Nr. 5 lit. b BGB makes the special warning — that not objecting counts as agreement
        // — a validity condition of the fiction, not courtesy copy. Without it silence does not
        // bind, so a DeemedAccepted row written here would be a consent record the package can
        // refute from its own proof table. `$noticeProved` is that table's answer: a legal_notices
        // row for this (subject, version) whose mandatory content actually rendered.
        //
        // This parameter is required rather than defaulted to true on purpose. A default would let
        // any future call site create consent out of silence by not passing it, which is the
        // one mistake this check exists to prevent.
        if (! $noticeProved) {
            return false;
        }

        // No recorded action at all: nothing answered the notice, and its proof is in place, so
        // silence binds.
        if (! $latest instanceof LegalConsent) {
            return true;
        }

        // They answered the notice in time — silence never bound them.
        if ($latest->action === ConsentAction::Objected || $latest->action === ConsentAction::Terminated) {
            return false;
        }
        // Anything that is neither an answer to the notice nor an acceptance — a withdrawal, a
        // decline, an opt-in request still awaiting confirmation. All of them leave the subject
        // holding nothing, which is exactly who the fiction is for, so silence binds.
        //
        // This has to answer before the version comparison below, and at the current version the
        // two disagree: that version is not older than this one, so without this return a
        // withdrawal recorded against the current text would read as "already settled". A
        // withdrawal is not an answer to a change that came after it.
        if (! $latest->action->isAccepting()) {
            return true;
        }

        // An accepting action, so the only question left is which version it accepted. This one
        // means an express acceptance landed after the sweep took its ledger snapshot — the
        // snapshot deliberately freezes the paged set, so this live read is the only thing that
        // can see it, and without the comparison a real, actively-given consent would be recorded
        // a second time as "bound by silence".
        //
        // Compare the version, not the major. A deemed-consent change is lawful only for a minor,
        // peripheral change (BGH XI ZR 26/20), and the publisher enforces that by refusing the mode
        // on a major bump of a contract — so under a major comparison the subject's major always
        // equaled the version's and silence bound nobody, which is the same assumption that made
        // the notice sweep select nobody.
        //
        // Compared by order rather than for equality, as the banner compares it. The sweep also
        // closes the window of an earlier version of the active major, and a later version of that
        // major carries the change it announced. A subject who accepted the later version holds the
        // change already, and so does one this sweep deemed, because the row of a deemed acceptance
        // names $version itself or a later one that carries it ({@see versionAgreedTo()}).
        // The row may also be a higher major accepted in another language ({@see latestThatCounts()}).
        return version_compare($latest->document_version, $version->version, '<');
    }

    /**
     * The version a subject agrees to by staying silent on $change: the newest one of its major in its
     * language before the next deemed change, and $change itself where nothing has followed it.
     *
     * A correction of its text and an info-only change after it carry $change, so the agreement names the
     * text they left. Another deemed change has an objection window of its own. Silence on $change agrees
     * to none of what that one announced, whether its window is still open or was closed in the same run.
     */
    public function versionAgreedTo(LegalDocument $change): LegalDocument
    {
        return $this->versionsOfItsMajor($change)
            ->filter(static fn (LegalDocument $other): bool => version_compare($other->version, $change->version, '>'))
            ->takeUntil(static fn (LegalDocument $later): bool => $later->noticeMode()->usesObjectionWindow())
            ->last() ?? $change;
    }

    /**
     * The deemed change that keeps silence on $change open: an earlier one it carries, or the same one in
     * another language, that can still be objected to. The one open longest where there are several, or null
     * where every such window has closed.
     *
     * A later change can be announced with the nearer deadline. An agreement to it would name a text whose
     * earlier change the subject may still reject. The languages of one change can have different deadlines as
     * well. An objection counts in all of them, and so does the version a party holds, so an agreement booked
     * in the first language would take away the objection the notice in another one still offers. Nobody is
     * bound to $change before the last of these deadlines. A language published after the agreement was booked
     * is not known here yet, and it undoes no agreement. One that has published a new major since still counts:
     * its banner and its form show the new major alone, but its notice named the deadline, and an objection that
     * is recorded another way counts until then.
     */
    public function stillOpenBefore(LegalDocument $change, CarbonImmutable $now): ?LegalDocument
    {
        return LegalDocument::model()::query()->withoutGlobalScopes()
            ->whereKeyNot($change->getKey())
            ->where('key', $change->key)
            // Null on a version created in this process, until it is read back.
            ->where('tenant_id', $change->tenant_id ?? '')
            ->where('major_version', $change->major_version)
            ->where('notice_mode', NoticeMode::DeemedConsent->value)
            ->where('objection_deadline', '>', $now)
            ->orderBy('objection_deadline')
            ->get()
            ->filter(static fn (LegalDocument $other): bool => version_compare($other->version, $change->version, '<='))
            ->last();
    }

    /**
     * What decides whether silence binds the subject to $version: their most recent action on the
     * document that has a say in it, read live, or null where none has.
     *
     * An objection and a termination are declarations about the contract, so they count in every
     * language. Each is recorded in the language of the screen it was given on, or in the default
     * language where the caller names none, and that need not be the language the change was announced
     * in. What the subject agreed to is read in the language of $version alone, because an agreement by
     * silence is recorded per language: a party who stays silent in two of them is bound to both texts.
     *
     * An objection that answers $version rules its fiction out. One that answered an earlier change does
     * so until the subject expressly accepts that change, as its version or a later one. An objection that
     * answered nothing is passed over, and the action before it decides, so a subject who ended the
     * contract before objecting stays ended. They are a party to the text of $version again once they
     * expressly accept the document in its language, and no objection from before the termination counts
     * from then on. An agreement booked from their silence settles neither an objection nor a termination.
     *
     * An acceptance of a higher major than $version's, in whatever language, decides instead of the action in the
     * language of $version while it is the newest one that is not neutral, which is what the subject holds. An
     * agreement booked from their silence would be newer than it and lower the major held.
     */
    public function latestThatCounts(Model $subject, LegalDocument $version): ?LegalConsent
    {
        $subjectId = SubjectKey::for($subject);

        // A subject without a key names nobody, and `subject_id = null` would read rows of its type
        // written without a key as this one's.
        if ($subjectId === null) {
            return null;
        }

        $rows = LegalConsent::model()::query()
            ->whereIn('subject_type', SubjectTypes::of($subject))
            ->where('subject_id', $subjectId)
            ->where('document_key', $version->key)
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            // One subject's history of one document: a few rows, which a buffered cursor holds.
            ->cursor();

        $inItsLanguage = null;
        $holding = null;
        $partyAgain = false;
        $acceptedSince = [];

        foreach ($rows as $row) {
            // The row the gate reads the major held from: the newest one that is not neutral, in any language.
            if (! $row->action->isNeutral()) {
                $holding ??= $row;
            }

            if ($row->action === ConsentAction::Objected) {
                if ($this->answers($row, $version) || $this->standsAgainstAnEarlierChange($row, $version, $acceptedSince)) {
                    return $row;
                }

                continue;
            }

            // Accepted again in the language of $version, the subject is a party to that text again. What
            // they did before they ended the contract says nothing about the one they entered since.
            if ($row->action === ConsentAction::Terminated) {
                return $partyAgain ? $this->unlessAHigherMajorIsHeld($inItsLanguage, $holding, $version) : $row;
            }

            $expressly = $row->action->isAccepting() && $row->action !== ConsentAction::DeemedAccepted;

            if ($expressly) {
                $acceptedSince[] = $row->document_version;
            }

            if ($row->locale === $version->locale) {
                $inItsLanguage ??= $row;
                $partyAgain = $partyAgain || $expressly;
            }
        }

        return $this->unlessAHigherMajorIsHeld($inItsLanguage, $holding, $version);
    }

    /**
     * $holding where it accepts a higher major than the one of $version, $inItsLanguage otherwise.
     */
    private function unlessAHigherMajorIsHeld(?LegalConsent $inItsLanguage, ?LegalConsent $holding, LegalDocument $version): ?LegalConsent
    {
        return $holding instanceof LegalConsent && $holding->action->isAccepting() && $holding->document_major_version > $version->major_version
            ? $holding
            : $inItsLanguage;
    }

    /**
     * Every published version of the major $change belongs to, in its language, oldest first.
     *
     * @return Collection<int, LegalDocument>
     */
    private function versionsOfItsMajor(LegalDocument $change): Collection
    {
        return LegalDocument::model()::query()->withoutGlobalScopes()
            ->where('key', $change->key)
            ->where('locale', $change->locale)
            // Null on a version created in this process, until it is read back.
            ->where('tenant_id', $change->tenant_id ?? '')
            ->where('major_version', $change->major_version)
            ->get()
            ->sort(static fn (LegalDocument $one, LegalDocument $other): int => version_compare($one->version, $other->version));
    }

    /**
     * Whether $objection answers $change: its row names that version or a later one, in whatever language,
     * or it was declared since the announcement, whatever its row names. That is the version active in the
     * language of the screen, which can be the older text where the change has not reached that language.
     */
    private function answers(LegalConsent $objection, LegalDocument $change): bool
    {
        return version_compare($objection->document_version, $change->version, '>=')
            || ($change->announce_from !== null && $objection->accepted_at->greaterThanOrEqualTo($change->announce_from));
    }

    /**
     * Whether $objection stands against another deemed change of the document, as a rule one before
     * $version: it answered that change before its deadline, and its subject has not expressly accepted
     * it since. They never took the text $version builds on, and silence must not bind them to what they
     * rejected.
     * Any other objection answered nothing (§ 308 Nr. 5 BGB: the period to object begins with the notice).
     *
     * @param  list<string>  $acceptedSince  the versions the subject has expressly accepted since
     */
    private function standsAgainstAnEarlierChange(LegalConsent $objection, LegalDocument $version, array $acceptedSince): bool
    {
        $changes = LegalDocument::model()::query()->withoutGlobalScopes()
            ->where('key', $version->key)
            // A version created in this process has no tenant loaded until it is read back. Compared with
            // null it would find no change at all, and the objection would be passed over.
            ->where('tenant_id', $version->tenant_id ?? '')
            ->where('notice_mode', NoticeMode::DeemedConsent->value)
            ->where('objection_deadline', '>=', $objection->accepted_at)
            ->get(['version', 'announce_from'])
            ->filter(fn (LegalDocument $change): bool => $this->answers($objection, $change))
            ->map(static fn (LegalDocument $change): string => $change->version)
            ->all();

        // Where the version the row names is gone, nobody can tell whether it was a change. Passing over
        // an objection that did answer one would bind its subject by silence.
        if (! LegalDocument::model()::query()->withoutGlobalScopes()->whereKey($objection->document_id)->exists()) {
            $changes[] = $objection->document_version;
        }

        return array_any(
            $changes,
            static fn (string $change): bool => ! array_any($acceptedSince, static fn (string $accepted): bool => version_compare($accepted, $change, '>=')),
        );
    }
}
