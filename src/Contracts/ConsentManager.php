<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pushery\LegalConsent\Content\PublishedDocument;
use Pushery\LegalConsent\Content\PublishedVersion;
use Pushery\LegalConsent\Enums\ConsentAction;
use Pushery\LegalConsent\Enums\ConsentMethod;
use Pushery\LegalConsent\Models\LegalConsent;
use Pushery\LegalConsent\Models\LegalDocument;
use Pushery\LegalConsent\Support\ConsentContext;
use Pushery\LegalConsent\Support\RegistrationChecklistItem;
use Pushery\LegalConsent\Support\SubjectErasure;

/**
 * The headless core for recording and querying consent. Works on any Eloquent model as
 * a polymorphic subject; every write is a single append-only ledger entry.
 */
interface ConsentManager
{
    public function record(Model $subject, string $documentKey, ConsentAction $action, ConsentContext $context, ?string $locale = null): LegalConsent;

    /**
     * Record acceptance using the document type's natural action (granted for a real
     * consent, acknowledged for a mandatory document).
     *
     * Pass `$expectedContentHash` — the `content_hash` the subject was actually shown, captured at
     * render time — to guard against a mid-session release: if the active document no longer hashes
     * to it, a `DocumentChangedException` (409) is thrown instead of freezing a version the subject
     * never read (Art. 7(1)). Null skips the check.
     *
     * `$shownWording` is the sentence the subject actually read, for the case where it is not this
     * document's own published one: a registration line that names several texts under a single
     * sentence shows words no one of those documents carries, and freezing each document's own
     * wording would put a text nobody saw in the proof — on the record that exists to demonstrate
     * what they agreed to (Art. 7(1)). Null keeps the published wording, which is what a screen
     * rendering this package's own control shows. The document's identity is unaffected either
     * way: `content_hash` and `document_version` name the text, this names the sentence beside it.
     */
    public function accept(Model $subject, string $documentKey, ConsentContext $context, ?string $locale = null, ?string $expectedContentHash = null, ?string $shownWording = null): LegalConsent;

    /**
     * Record that a subject was shown an informational page the operator flagged for acknowledgment
     * at registration — not a consent, and never a gate.
     *
     * `$acknowledgmentWording` is the sentence your form put next to the page. It is required
     * because an informational document carries none of its own: the package never asks the reader
     * for anything on such a page, so the only truthful sentence is the one you showed. The ledger
     * stores it verbatim.
     *
     * Refuses a consent-bearing document (use `accept()`) and an informational page the operator has
     * not flagged. `$expectedContentHash` guards a mid-session release against the document body,
     * which is the only part this package rendered.
     */
    public function acknowledge(Model $subject, string $documentKey, ConsentContext $context, string $acknowledgmentWording, ?string $locale = null, ?string $expectedContentHash = null): LegalConsent;

    public function withdraw(Model $subject, string $documentKey, ConsentContext $context, ?string $locale = null): LegalConsent;

    /**
     * Record a Widerspruch: the subject objected to a change (rebutting a deemed-consent
     * fiction, § 308 Nr. 5 lit. a BGB) or objected to legitimate-interest processing
     * (Art. 21). Fires ConsentObjected so the app can stop the processing where required.
     *
     * Throws NotObjectableException for a real consent (which is withdrawn, not objected to) and
     * for an informational page (which binds nobody).
     */
    public function object(Model $subject, string $documentKey, ConsentContext $context, ?string $locale = null): LegalConsent;

    /**
     * Record that the subject exercised a free right to terminate before a change took
     * effect (§ 675g / § 327r Abs. 3 BGB / P2B). Fires ConsentTerminated so the app can end
     * the contract; the package only records the provable ledger entry.
     *
     * Throws NotTerminableException for anything that is not a contract — a privacy notice is
     * information, a consent is withdrawn, and an informational page binds nobody.
     */
    public function terminate(Model $subject, string $documentKey, ConsentContext $context, ?string $locale = null): LegalConsent;

    /**
     * Record the agreement a subject gave by silence: the objection window of a deemed-consent change
     * closed, and they neither objected nor terminated (§ 308 Nr. 5 BGB).
     *
     * The entry names `$version` and no other. `record()` writes against the active version, which can be
     * a further change of the same major whose own window is still open, and nobody has agreed to that one
     * yet.
     *
     * `legal-consent:close-objection-windows` calls this once it has checked the deadline, the delivered
     * notice and every objection. This method checks none of the three.
     */
    public function deemAccepted(Model $subject, LegalDocument $version): LegalConsent;

    /**
     * Record the first half of a double opt-in: the subject entered themselves, and nobody has yet
     * shown that whoever did so controls the address.
     *
     * The row does not make the consent held — that is the point of it. For advertising e-mail the
     * confirmed double opt-in is the German benchmark (§ 7 Abs. 2 UWG with Art. 7 DSGVO) and the
     * burden of proof lies with the controller (Art. 7(1)), so an unconfirmed entry must not read
     * as a consent anywhere: not in `statusFor()`, not in the gate, not in an Art. 15 export.
     *
     * Throws NotGrantableException for anything that is not a voluntary consent: a contract is
     * agreed where its full text is presented, and a confirmation link presents nothing.
     */
    public function requestConfirmation(Model $subject, string $documentKey, ConsentContext $context, ?string $locale = null): LegalConsent;

    /**
     * Record the second half: the subject followed the confirmation link, so the declaration and
     * the address belong to the same person. This is the row that makes the consent held.
     *
     * Requires a pending request as the subject's latest row for the document. Throws
     * NotConfirmableException when there is none, when the configured confirmation window has
     * closed, or when a new major version was published in between — confirming that one would
     * freeze a text the subject never read.
     */
    public function confirm(Model $subject, string $documentKey, ConsentContext $context, ?string $locale = null): LegalConsent;

    /**
     * The mandatory documents this subject still owes acceptance for.
     *
     * The models are partially hydrated — they carry the columns the gate reads and nothing else,
     * and they carry them with `exists = true`. Reading any other column off them returns null, or
     * throws a `MissingAttributeException` under `Model::shouldBeStrict()`. Call `refresh()` for a
     * full row, and `published()` for the agreed text itself: that is the read path, and it returns
     * the frozen bytes rather than a model.
     *
     * Guaranteed attributes: `id`, `key`, `locale`, `type`, `major_version`, `version`,
     * `source_version`, `title`, `ui_wording`, `content_hash`, `requires_explicit_optin`,
     * `requires_reconsent`, `notice_mode`, `announce_from`, `enforce_from`, `objection_deadline`,
     * `offers_termination`, `is_active`, `tenant_id`.
     *
     * @return Collection<int, LegalDocument>
     */
    public function outstanding(Model $subject, ?string $locale = null): Collection;

    /**
     * The mandatory documents this subject does not hold — the first-acceptance question.
     *
     * "Does not hold" is the exact predicate, and it is wider than "never accepted": a subject
     * whose holding an ending action dropped to zero — withdrawn, declined, a terminated contract —
     * is in this set too. That is deliberate. Somebody who terminated their contract terms holds no
     * contract, `hasCurrent()` says so, and a gate that skipped them would let an ending action buy
     * permanent access. The honest label for what they are asked next is a first-use gate, not a
     * re-consent: nothing changed, they hold nothing.
     *
     * {@see outstanding()} answers a different one and cannot answer this: it filters on the
     * notice mode, which states how a version change is communicated, and a first acceptance is
     * not a change. A document first published as a silent editorial version is therefore never
     * in `outstanding()`, while `statusFor()` has always reported it as owed — the two disagreed
     * about the same subject, and an application that trusted the first treated people as having
     * accepted a text they were never shown.
     *
     * Use this behind an interstitial after sign-in and record with
     * {@see ConsentMethod::FirstUseGate}. Once the subject holds
     * anything for a key, the next version is a change and belongs to `outstanding()`.
     *
     * Partially hydrated with the same guaranteed attributes as `outstanding()`.
     *
     * @return Collection<int, LegalDocument>
     */
    public function firstAcceptance(Model $subject, ?string $locale = null): Collection;

    /**
     * What `EnsureLegalConsent` stops a subject for: the documents {@see outstanding()} returns
     * and, with `$firstAcceptance`, the ones {@see firstAcceptance()} returns, from one read of the
     * ledger.
     *
     * Asked one at a time, the two questions read the subject's ledger twice, and the ledger grows
     * with the age of the account. A document owed under both, a gating version the subject has
     * never accepted, is in the result once. A screen that records the answers asks the two one at
     * a time, so that each acceptance carries the method its own question implies.
     *
     * Partially hydrated with the same guaranteed attributes as `outstanding()`.
     *
     * @return Collection<int, LegalDocument>
     */
    public function owed(Model $subject, ?string $locale = null, bool $firstAcceptance = false): Collection;

    /**
     * Whether the subject currently holds the active major version of a document.
     */
    public function hasCurrent(Model $subject, string $documentKey, ?string $locale = null): bool;

    /**
     * The same question as {@see hasCurrent()}, asked about several documents at once, from one read
     * of the subject's ledger for the keys that have a published document.
     *
     * A key with no active document is `false`. So is one whose document is an informational page,
     * unless the operator flagged that page for acknowledgment: then the answer says whether the
     * subject saw its current version, which never means they are bound by it.
     *
     * @param  list<string>  $documentKeys
     * @return array<string, bool>
     */
    public function hasCurrentMany(Model $subject, array $documentKeys, ?string $locale = null): array;

    /**
     * A per-document status map for the subject.
     *
     * ## Which language it answers about, which is not always the one you asked for
     *
     * `$locale` is the language the subject is reading, not a filter on what they owe. A mandatory
     * document that has no version in that language is still legally required, so this resolves it
     * the same way registration does — the requested locale, then `fallback_locale`, then
     * `default_locale` — and reports on whatever the first hit is. The keys are the same ones
     * {@see self::registrationChecklist()} returns for that locale, by construction: both sit on
     * `EnforceableDocumentCache::resolvedFor()`.
     *
     * They did not always. The checklist walked the chain and this read the strict per-locale set,
     * so a reader in an untranslated language was shown two mandatory documents and then told
     * nothing about them — and an application combining the two to ask what an account still owes
     * read that silence as "nothing owed". A voluntary consent is deliberately not resolved that
     * way: it may never be required, so not published here means not offered here.
     *
     * @return array<string, array{key: string, accepted_major: int, current_major: int, requires_explicit_optin: bool, outstanding: bool, pending_confirmation: bool, retired: bool, accepted_version: string|null, accepted_at: string|null}>
     */
    public function statusFor(Model $subject, ?string $locale = null): array;

    /**
     * The subject's full, chronological consent history — an Art. 15/20 export payload.
     *
     * @return list<array<string, mixed>>
     */
    public function history(Model $subject): array;

    /**
     * Strip the subject from both proof ledgers under Art. 17, keeping the proof itself.
     *
     * The document, its version, the frozen wording, the action and the instant all survive —
     * Art. 17(3)(b)/(e) — as does `subject_token`, the pseudonym that still ties the two ledgers
     * together. What goes is every column naming the person.
     *
     * A notice row keeps its body, the text that was sent: it is the durable-medium proof, and its
     * hash cannot be rewritten. The shipped notices build it from the document alone, so it names
     * nobody. A notification class of the application's own that writes the recipient into a line
     * leaves them in the body, and the delivery proof logs a warning the first time it sees one.
     *
     * It is not an update. Both ledgers refuse every UPDATE, so each row is deleted and written
     * again without those columns, at its original id and inside one transaction. Where tamper
     * evidence is on, the subject's chain is re-linked as part of the same operation: the erased
     * columns are inputs to the row hash, so a rewrite that did not re-link would leave the
     * verifier reporting tampering on a lawful erasure for good.
     */
    public function forget(Model $subject): SubjectErasure;

    /**
     * The published document a public page must render: the frozen row's verbatim bytes and
     * stored hash — the same text the ledger proves the subject accepted. Null when nothing is
     * published for that (key, locale); it never throws, so a public page can render an "in
     * preparation" shell instead of failing.
     *
     * This is the read path. Rendering the configured source instead (see LegalSourceRenderer)
     * shows text that may have drifted from the published row, which silently breaks the one
     * promise the ledger makes.
     */
    public function published(string $documentKey, ?string $locale = null): ?PublishedDocument;

    /**
     * The version {@see published()} finds, without its text: the acceptance sentence, the content
     * hash, the version, the type and the notice mode. Null when nothing is published for that
     * (key, locale), with the same fallback as the text; it never throws.
     *
     * For a form that shows the sentence on every render and the document behind a link. It is read
     * from the cached set of active documents the consent gate reads, so it costs no query after
     * the first, and a publish refreshes it.
     */
    public function publishedVersion(string $documentKey, ?string $locale = null): ?PublishedVersion;

    /**
     * The consent controls a registration form must render, derived from what is actually
     * published rather than from a list the form hardcodes — so renaming, unpublishing, or
     * publishing a document in another language cannot leave the form silently wrong.
     *
     * Without a locale it answers for the application locale, the one the registration rules and
     * the recorder read, so the form, its validation and its proof resolve the same documents.
     *
     * @return list<RegistrationChecklistItem>
     */
    public function registrationChecklist(?string $locale = null): array;
}
