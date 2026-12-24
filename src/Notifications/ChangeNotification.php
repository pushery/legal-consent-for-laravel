<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Override;
use Pushery\LegalConsent\Content\RenderPipeline;
use Pushery\LegalConsent\Contracts\ResolvesNoticeIdentity;
use Pushery\LegalConsent\Contracts\SendsNoticeMail;
use Pushery\LegalConsent\Models\LegalDocument;
use Pushery\LegalConsent\Notifications\Concerns\RendersChangeItems;
use Pushery\LegalConsent\Support\CalendarDate;
use Pushery\LegalConsent\Support\ConsentGate;
use Pushery\LegalConsent\Support\MarkdownText;
use Pushery\LegalConsent\Support\NoticeMailConfig;
use Pushery\LegalConsent\Support\TenantContext;

/**
 * What the three notice-mode notifications share, and the seams a consuming developer activates.
 *
 * Not final, and that is the whole point: a consumer subclasses one of the three to change how a
 * legally-required notice reads without reimplementing the dispatch, the proof rendering or the
 * mode routing. Everything `protected` here is therefore public surface for them — which is why
 * there are exactly three members a subclass must supply, and why the shared behavior is one
 * method (`envelope()`) rather than a dozen hooks.
 *
 * The three:
 *  - {@see translationGroup()} — where this notice's lines live under `notifications.*`;
 *  - `toMail()` — the ORDER of the lines, which is legal substance and not shared. The § 308
 *    Nr. 5 lit. b warning has to precede the call to action, a re-consent notice names the date
 *    to agree by there as well, and what follows the button differs per mode. A base class that
 *    assembled the mail would be deciding that.
 *  - `mandatoryContentPresent()` — what this mode's regime actually demands.
 *
 * Every seam is inert by default, with two exceptions: the package's own Markdown shell and its
 * theme. Laravel's global template greets with "Hello!", closes with "Regards," and explains "If
 * you're having trouble clicking", all resolved from the application's translations, so a German
 * § 126b declaration would arrive wrapped in another language. `notice_mail.view` set to null opts
 * back out. The theme starts from the application's own and sets the notice apart from the note
 * under it; `notice_mail.theme` set to null leaves the application's theme alone. Neither of the
 * two writes a line.
 *
 * Inert matters more here than elsewhere: the notice body is hashed into an append-only proof row,
 * so a seam that changed the mail without being asked for would move the bytes of a document
 * nobody can correct afterwards. Only two things ever reach that body — the lines a subclass
 * writes, its heading among them, and the declarant footer, which appears only once someone has
 * configured a declarant.
 *
 * A notice goes through the queue encrypted with the application key, because its job names the
 * recipient and the document. A subclass inherits that, and so does every class
 * `notice_mail.notification.<mode>` names, since each one extends this class.
 */
abstract class ChangeNotification extends Notification implements SendsNoticeMail, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RendersChangeItems;

    /**
     * Every column of `legal_documents`, so {@see getQueryForModelRestoration()} can name what a
     * queued notice needs by subtraction instead of by an allow-list that would silently drop a
     * column added later, the failure mode being a legal text rendered from a null. A column added
     * to the table belongs in this list as well.
     *
     * @var list<string>
     */
    public const array DOCUMENT_COLUMNS = [
        'id', 'key', 'type', 'requires_explicit_optin', 'locale', 'tenant_id', 'version',
        'major_version', 'minor_version', 'patch_version', 'title', 'content_format', 'content',
        'content_hash', 'ui_wording', 'source_driver', 'source_reference', 'requires_reconsent',
        'change_summary', 'is_active', 'published_at', 'announce_from', 'enforce_from',
        'notified_at', 'created_at', 'updated_at', 'notice_mode', 'change_class', 'regime',
        'notice_period_days', 'offers_termination', 'keeps_unmodified_offered',
        'objection_deadline', 'objection_closed_at', 'source_hash', 'render_fingerprint',
        'objection_min_days', 'source_version',
    ];

    /**
     * Whether this notice goes out by mail and on no other channel ({@see byMailAlone()}).
     *
     * Protected rather than private, because a queued notice is written from the properties its own
     * class can see, and a private one declared here is not among those of a subclass.
     */
    protected bool $mailAlone = false;

    public function __construct(public readonly LegalDocument $document) {}

    /**
     * This notice for a subject that is owed its mail again and has it on the other channels already.
     *
     * A mail that did not go out is tried again, and the channels beside it had their turn in the
     * first attempt: on every channel again, the `database` one would store the notice once per
     * attempt. The notice sweep sends this copy to a subject whose mail failed.
     */
    public function byMailAlone(): static
    {
        $notice = clone $this;
        $notice->mailAlone = true;

        return $notice;
    }

    /**
     * Whether this notice carries its mandatory content in the language of its version.
     *
     * {@see mandatoryContentPresent()} asks the translator in the language the application runs in at
     * the moment. The notice is rendered and proved in the version's own language, so asked in any
     * other it would pass on a translation the subject never receives.
     */
    public function completeInItsLanguage(): bool
    {
        $original = app()->getLocale();
        app()->setLocale($this->document->locale);

        try {
            return $this->mandatoryContentPresent();
        } finally {
            app()->setLocale($original);
        }
    }

    /**
     * Columns a queued notice job does not need restored with its document.
     *
     * `SerializesModels` puts a model identifier in the payload — 1.9 KB rather than 424 KB, which
     * is right — and the worker then restores the row with `select *`. That pulls the whole legal
     * text back out of the database for every recipient, and `content` is allowed up to 512 KB
     * ({@see RenderPipeline}) while a notice renders the title, the
     * version, the key, the dates and the notice mode. At a hundred thousand recipients that is
     * tens of gigabytes moved for text no mail ever shows.
     *
     * Narrowed here rather than on the model, deliberately: a `newQueryForRestoration()` override
     * would apply to every restore of a LegalDocument anywhere, and only this path is known to be
     * safe. A subclass whose `toMail()` reaches for the body widens the list back.
     *
     * @return list<string>
     */
    protected function documentColumnsNotRestored(): array
    {
        return ['content'];
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<array-key, mixed>|int  $ids
     * @return Builder<TModel>
     */
    #[Override]
    protected function getQueryForModelRestoration($model, $ids): Builder
    {
        $query = parent::getQueryForModelRestoration($model, $ids);

        if (! $model instanceof LegalDocument) {
            // A consumer subclass may carry other models of its own, and the narrowing below is
            // only known to be safe for the document this notice is about.
            return $query;
        }

        return $query->select(array_diff(self::DOCUMENT_COLUMNS, $this->documentColumnsNotRestored()));
    }

    /**
     * The `notifications.*` group this notice's lines live under — `contract`, `deemed`, or
     * `informational.contract` / `informational.acknowledgement`.
     */
    abstract protected function translationGroup(): string;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if ($this->mailAlone) {
            return ['mail'];
        }

        $channels = config('legal-consent.notifications.channels', ['mail', 'database']);

        if (is_array($channels)) {
            $strings = array_values(array_filter($channels, is_string(...)));

            if ($strings !== []) {
                return $strings;
            }
        }

        return ['mail', 'database'];
    }

    /**
     * The last thing every `toMail()` does: put the mode-specific lines into the shared envelope.
     *
     * Order of operations is deliberate. The subject is decorated first, because it is the first
     * line of the proof body; the declarant is appended as an outro line, so it is inside the
     * hashed body rather than in the template — a § 126b declaration that lived only in the view
     * would be absent from the very row that exists to prove it. Everything after that is
     * transport (sender, reply-to, shell) and never touches the body.
     */
    protected function envelope(MailMessage $mail): MailMessage
    {
        $mail->subject = $this->decoratedSubject($mail->subject);

        $identity = app(ResolvesNoticeIdentity::class)->forDocument($this->document);

        if ($identity->isDeclared()) {
            // The declarant is whatever the configuration or a tenant typed about itself, so it is set into the line
            // as text, like the title.
            $issuer = trans('legal-consent::notifications.common.issuer');
            $mail->line($this->withText(is_string($issuer) ? $issuer : '', ['declarant' => $identity->declarationLine()]));
        }

        $from = NoticeMailConfig::from();

        if ($from !== null) {
            $mail->from($from[0], $from[1]);
        }

        $replyTo = NoticeMailConfig::replyTo() ?? $identity->replyTo;

        if ($replyTo !== null) {
            $mail->replyTo($replyTo);
        }

        $view = NoticeMailConfig::view();

        if ($view !== null) {
            // The name is the host's, from config, and nothing here can prove the view exists.
            // Laravel resolves it when the notice renders and throws if it does not, which is the
            // failure a legal notice should have: loud and before anything is sent, rather than a
            // silent fall back to the global template.
            //
            // ->markdown(), never ->view(). A plain view renders only its own template, which does
            // not have to print introLines and outroLines, while the proof body is still built
            // from them: the proof would certify lines the subject may never have seen, and
            // mandatory_content_ok would keep saying true.
            /** @var view-string $view */
            $mail->markdown($view, [
                'identity' => $identity,
                'document' => $this->document,
                // So the shell can leave the do-not-reply note out when a reply address is
                // configured — telling a subject not to reply to an address that accepts replies
                // is the kind of small wrongness that makes a legal notice look automated.
                'replyTo' => $replyTo,
            ]);
        }

        $theme = NoticeMailConfig::theme();

        if ($theme !== null) {
            $mail->theme($theme);
        }

        return $mail;
    }

    /**
     * A prefix and an effective date are both off by default, because the subject is the first
     * line of the hashed proof body: switching either on changes the hash of every notice written
     * from then on. Fine as a decision, wrong as a side effect.
     */
    private function decoratedSubject(?string $subject): string
    {
        // Every shipped notice sets a subject before this runs, so the cast changes nothing for
        // them. It stays for a subclass that sets none: the subject is then null, and this
        // has to return a string.
        $subject = (string) $subject;
        $prefix = NoticeMailConfig::subjectPrefix();

        if ($prefix !== null) {
            $subject = "{$prefix} {$subject}";
        }

        $enforceFrom = $this->document->enforce_from;

        if (NoticeMailConfig::showsEffectiveDateInSubject() && $enforceFrom instanceof CarbonImmutable) {
            return trans('legal-consent::notifications.common.subject_effective', [
                'subject' => $subject,
                'date' => $this->readableDate($enforceFrom),
            ]);
        }

        return $subject;
    }

    /**
     * Where the notice sends the subject to act. Identical for all three modes: the consent route
     * is where a subject reviews, agrees, objects or terminates.
     */
    protected function ctaUrl(): string
    {
        $name = config('legal-consent.routes.consent_name');

        // The `!== ''` is redundant against `Route::has('')`, which is false. It stays as the
        // cheaper half of the pair: a name only reaches the router when there is a name to look up.
        if (is_string($name) && $name !== '' && Route::has($name)) {
            return route($name);
        }

        $path = config('legal-consent.routes.consent_path', '/legal-consent');

        return url(is_string($path) ? $path : '/legal-consent');
    }

    /**
     * The last gate before a notice actually leaves, and the only one that runs in the worker.
     *
     * The audience is resolved when the sweep runs; the mail goes out when a queue worker picks
     * the job up, which can be minutes later under load. A subject who agreed in between has
     * already done the thing the notice is about to ask them to do, and telling them again is at
     * best noise — at worst, for a re-consent notice, it reads as if their agreement did not
     * register. A subject who ended the document in between is no party any more, and a notice in
     * any mode would read as if their termination did not register.
     *
     * Of a subject who is still a party only the gating mode asks more, and only skips a document
     * that no longer gates them. An info-only or deemed-consent notice is owed to every party,
     * whatever they agreed to, so suppressing one would drop a legally required communication. The
     * one exception is a deemed-consent notice whose objection deadline has passed, and its own
     * class says why ({@see DeemedConsentNotice::shouldSend()}).
     *
     * The question is asked in the tenant of the version, the way its delivery proof is written.
     * A worker has nobody signed in, so the ambient tenant is the shared bucket, where a subject of
     * any other tenant holds nothing and has ended nothing.
     *
     * A notice that goes out by mail alone answers for its channel first. `via()` says so already,
     * and a subclass may override it to name channels of its own, which this holds back as well.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($this->mailAlone && $channel !== 'mail') {
            return false;
        }

        if (! $notifiable instanceof Model) {
            return true;
        }

        // Restricted to the one key this answer turns on. The question runs in the worker, once
        // per recipient, and the ledger it reads grows for the life of the account — so the
        // unrestricted fold made a single-key yes/no cost more the longer someone had been a
        // customer, for rows it then threw away.
        $tenantId = $this->document->getAttribute(TenantContext::COLUMN);

        $standing = app(TenantContext::class)->forTenant(
            is_string($tenantId) ? $tenantId : '',
            fn (): array => new ConsentGate()->standingFor($notifiable, [$this->document->key]),
        );

        if (isset($standing['ended'][$this->document->key])) {
            return false;
        }

        // "Has this subject already accepted this version's major", not "is it outstanding now".
        // The two differ exactly where it matters: a re-consent notice is usually the advance
        // announcement of a change whose enforce_from is still in the future, so the document is
        // not yet enforceable and `outstanding()` would report nothing — suppressing every
        // scheduled notice the package exists to send.
        return ! $this->document->noticeMode()->gates()
            || ! ConsentGate::holds(ConsentGate::holdingsOf($standing), $this->document->key, $this->document->major_version);
    }

    /**
     * A date the way the reader of this notice writes one: in the language the mail is rendered in,
     * never in the ISO form a machine reads. The deadline of a deemed consent is the core of its
     * notice (§ 308 Nr. 5 lit. b BGB), and it has to read as a date in the sentence around it. The
     * `toArray()` payloads keep the ISO form, because a program reads those.
     *
     * The admin screens write a date the same way, through {@see CalendarDate::readable()}, which
     * also says what a language without a long date format gets.
     */
    protected function readableDate(?CarbonImmutable $date): string
    {
        return $date instanceof CarbonImmutable ? CalendarDate::readable($date, app()->getLocale()) : '';
    }

    /**
     * A translated line, or '' when the key does not resolve.
     *
     * Never the raw key: an untranslated token in a legal notice is not content, and
     * `mandatoryContentPresent()` has to be able to see that it is missing.
     *
     * @param  array<string, string>  $replace
     */
    protected function translate(string $key, array $replace = []): string
    {
        $transKey = "legal-consent::notifications.{$this->translationGroup()}.{$key}";
        $translated = trans($transKey, $replace);

        return is_string($translated) && $translated !== $transKey ? $translated : '';
    }

    /**
     * A line with the values somebody typed set into it as text, or the line as it is when it names none.
     *
     * The mail is Markdown, and a document's title is typed by whoever adds a version, so a title written
     * as a Markdown link would reach every recipient as one, and a web address in it would be linked by a
     * mail program. MarkdownText sets each value as text and escapes the line the way `{{ }}` would. A line
     * that names none of the values stays the string it was, so a notice without them records the body it
     * always recorded.
     *
     * @param  array<string, string>  $typed
     */
    protected function withText(string $line, array $typed): Htmlable|string
    {
        foreach (array_keys($typed) as $key) {
            if (stripos($line, ':'.$key) !== false) {
                return MarkdownText::interpolate($line, $typed);
            }
        }

        return $line;
    }

    /**
     * The mail with its heading as its first line: a Markdown heading that names what changes and
     * addresses nobody.
     *
     * A line rather than the greeting of the mail. Every view that renders the notice prints its
     * lines, a copy of the shell published before the heading existed included, and the proof row is
     * built from them, so the heading is in the record because it is in the mail. Laravel's own
     * template, where an application chose it, still greets above it. A heading that does not
     * resolve is left out rather than printed empty.
     */
    protected function withHeading(MailMessage $mail, Htmlable|string $heading): MailMessage
    {
        $text = trim($heading instanceof Htmlable ? $heading->toHtml() : $heading);

        if ($text === '') {
            return $mail;
        }

        return $mail->line($heading instanceof Htmlable ? new HtmlString('# '.$text) : '# '.$text);
    }

    /**
     * A line in bold: the sentence of a notice its reader must not miss, the date by which to act or
     * from which the change applies. A line that did not resolve stays as it is rather than becoming
     * a pair of asterisks.
     */
    protected function emphasized(Htmlable|string $line): Htmlable|string
    {
        $text = trim($line instanceof Htmlable ? $line->toHtml() : $line);

        if ($text === '') {
            return $line;
        }

        return $line instanceof Htmlable ? new HtmlString('**'.$text.'**') : '**'.$text.'**';
    }
}
