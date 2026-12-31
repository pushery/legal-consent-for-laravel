# Changelog

All notable changes to `pushery/legal-consent-for-laravel` are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/) and
the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.70.0] - 2026-12-31

### Added

- **`legal-consent:doctor` names each version still active in a language that `legal-consent.locales` no longer lists.** Dropping a language withdraws nothing, so such a version stays the record of what was accepted.
- **`NoticeMode::asksForAgreement()` answers whether a notice mode asks for an agreement.** `--deemed` and `--active` do, `--editorial` and `--info` do not.

### Changed

- **The WireKit views are chosen from WireKit 2.76.0 on.** A host on WireKit 2.75.1 or older gets the plain views until it updates WireKit, and the suggestion names 2.76.0.

### Fixed

- **A language dropped from `legal-consent.locales` no longer holds up corrections and notices in the others.** Its published version stays active, and a publish compared its notice mode with that version as well. With `1.1.0` out as `--info` in seven languages and five of them dropped, `1.1.1 --editorial` was refused in the other two, and the message asked for the five to be published along, which the list no longer allows. `--editorial` and `--info` ask nobody for an agreement, so they are compared with the listed languages only. `--deemed` and `--active` are still refused, because agreements given in the dropped language may be on file, and the message names the ways that are open: the next major version, and for `--deemed` listing the language again and publishing every language together. `legal-consent:verify-documents` passes over a dropped language in the same way, beside an `--editorial` or `--info` version.

## [0.69.1] - 2026-12-30

### Fixed

- **A dry run that code asks for writes nothing.** A switch handed over from code can arrive as the text `1`, as with `tenants:run legal-consent:draft-from-source --option=dry-run=1` of `stancl/tenancy`. `legal-consent:draft-from-source` took it for no dry run and wrote the drafts, and it passed over `--refresh`, `--replace-unchecked` and `--reviewed` the same way. `legal-consent:verify-documents` reported a placeholder as a warning although `--placeholders-fail` was asked for. Every command of the package now reads such a switch as on or off, and refuses an empty value or any other word before it reads or writes anything. The texts `false`, `no` and `off` used to count as set in `legal-consent:dispatch-notices`, `legal-consent:publish` and `legal-consent:changes`. They count as not set now, so a call with `--dry-run` set to `false` starts the real run. Nothing changes on the command line.
- **The advice about a mailer that sends to nobody names the setting that decides.** Laravel reads a `mail.driver` of an older mail configuration before `mail.default`, so pointing `MAIL_MAILER` at another mailer changed nothing there, and it reads a `mail.url` beside it that names a transport before the driver. `legal-consent:doctor` and the report of `legal-consent:dispatch-notices` now say so and ask to change the one that decides: the `mail.url` where it names a transport, the `mail.driver` otherwise. Removing both is the other way. Without a `mail.driver` the advice is as before.
- **Silence on a deemed change books no agreement below a major the party already holds.** A party who was told of a change in one language and then accepted a new major in another was still recorded as agreeing to the change by silence once its window closed. That agreement became the newest one on file, so the page in the other language asked for the new major again. `legal-consent:close-objection-windows` books nothing for such a party now. An agreement already booked this way stays in the ledger, and accepting the new major once more settles it.
- **A notice that stays in the log gets no delivery proof beside a `mail.url` that is no text either.** Beside a `mail.driver` of an older mail configuration, Laravel passes over a `url` of `false`, finds no transport in `true` or a number, and reads the text of an object such as `Uri::of('log://localhost')`. The deliverability check took each of them for a mailer that delivers, also with `mail.driver` on `log`. It reads them as Laravel does now, an object in the entry of a mailer as well: such a notice is held back before it is sent, and the attempt counts as failed.

## [0.69.0] - 2026-12-24

### Changed

#### Breaking changes

- **`ConsentManager` has one method more, `deemAccepted()`.** It records that a subject agreed to a version by silence, and `legal-consent:close-objection-windows` books its agreements through it.

  **Upgrade:** a class of the application's own that implements the contract needs `deemAccepted(Model $subject, LegalDocument $version): LegalConsent`, without which PHP refuses to load it. A class that decorates the package's manager can pass the call through.
- **`EnforceableDocumentCache::governingVersionOf()` is replaced by `announcedChangesFor()`.** The old method named one announced change of a document. The new one takes a language and lists the announced changes of all its documents, the oldest of each document first.
- **`NoticeAttempts::unreachable()` is replaced by `AffectedSubjectResolver::countUnreachable()`.** The old method counted the notices given up for every version at once. The new one takes one version and counts the subjects of its audience whose notice failed `notifications.max_attempts` times and for whom no proof of one is on record.

### Fixed

- **A notice for a mailer that delivers to nobody is held back and gets no delivery proof.** The `log` and `array` transports hand the message back as sent while it stays in the application log or in memory, and the `legal_notices` row written over them said the notice had gone out. A notice for a mailer that ends on either of them, directly or as a member of a `failover` or `roundrobin` mailer, is now held back before it is sent, and the attempt counts as failed, as it does for a subject without a mail address: the subject is tried again, reported as unreachable after `notifications.max_attempts`, and no objection window closes on them by silence. The message the mail channel hands back does not say which member of a `failover` mailer sent it, so a list that puts `log` behind a transport that sends holds the notice back as well, rather than serving its subject again on every retry. A listener of the application's own that answers `NotificationSending` first, or a send inside `Event::defer()`, keeps the package from holding a notice back: one that goes out over such a list that way gets no row and is not sent again, and its subject is reported as unreachable. While the application runs its tests, notices go out over any mailer and get their row, and with `durable_medium.proof` off nothing is held back. `legal-consent:doctor` names a default mailer that sends to nobody and still exits 0, and `legal-consent:dispatch-notices` names it where it reports subjects as unreachable.

  **Upgrade:** wherever change notices go out, set `MAIL_MAILER` to a mailer that sends, and take `log` out of a `failover` mailer they go through. Laravel's own default for `MAIL_MAILER` is `log`. A row written over such a mailer before this release stays as it is, because `legal_notices` takes no update, and it still counts as served.
- **A notice whose mail did not go out is tried again by mail alone.** The dispatch sweep sent the next attempt on every configured channel, so a subject whose mailbox refused the notice found the same notice in the application once per attempt, up to three times at the shipped `notifications.max_attempts`. The other channels have had their turn in the first attempt, so the retry leaves them alone now, also for a notice class of the application's own that names its channels in `via()`. The same holds for an attempt recorded before the application registered a morph map, and its count goes on under the alias instead of starting again. A notice that was lost on its way still goes out on every channel again, and so does every notice after `legal-consent:renotify`.
- **A notice that did not arrive is sent again to its own subject alone.** One refused mail, or one notice lost on its way, put the whole version back, and the next `legal-consent:dispatch-notices` wrote to every party without a delivery proof, including everybody who had registered on the new text after the notice went out. The version keeps its `notified_at` now, and the next run serves the subjects of those notices and nobody else, with `--dry-run` naming the same number. An attempt whose subject is owed nothing any more, because its account is gone or it has agreed to the version, ends with that run instead of bringing the version back on every one. A subject whose mail had failed before `mail` was taken out of `notifications.channels` gets the notice once more on the channels that are left, and not on every run. With `durable_medium.proof` off no recorded attempt brings a version back, and neither does a failed notice to a bare address through `Notification::route()`. A version an earlier release had put back before the update is still swept once more as a whole.
- **A subject is reported as unreachable only for as long as its notice is owed.** Once a notice had failed `notifications.max_attempts` times, `legal-consent:dispatch-notices` named its version on every run and ended with a failure, also after the subject had signed in and accepted the version, and after a later major had replaced it. Such a subject is no longer counted. Past the objection deadline of a deemed consent no notice goes out any more, so from then on the subject counts in the report of `legal-consent:close-objection-windows` alone.
- **A re-consent is not announced to whoever accepted the new major in another language.** The gate takes an acceptance in whichever language it was given, while the audience of the notice read only the language of the version. A subject who had accepted the new major in another one had a notice queued that the worker held back, and after `notifications.max_attempts` of them it was reported as unreachable. `legal-consent:dispatch-notices`, its `--dry-run` and the number of people under a release leave these subjects out now.
- **A subject whose notice went out without its mandatory content gets the complete one.** `legal-consent:dispatch-notices` names a version whose notice lacks such a line, and the repair it asks for is to correct the wording and run `legal-consent:renotify`. The proof of the deficient notice counted as served all the same, so the sweep after the repair wrote to nobody and ended with a success, and no objection window closed on those subjects by silence. Once the lines are corrected such a proof no longer counts, and after `legal-consent:renotify` the next sweep sends each of those subjects the complete notice, once, with its proof beside the first one. Until then it still counts, so no run sends the same text again. A version whose wording was corrected under an earlier release is repaired the same way. `--dry-run` names a version whose notice lacks its mandatory content and exits with a failure for it, as the run does.
- **A `notifications.max_attempts` above 32767 no longer ends the notice sweep on PostgreSQL.** The attempts are counted in a column that ends at that number there, and `legal-consent:dispatch-notices` compared it with a limit the column cannot hold, so every run stopped at a database error before it wrote to anybody. A higher limit counts as 32767 now, on every engine.
- **A morph map that gives a class its own name no longer takes its subjects out of the notices.** With `User::class => User::class` in the map, or on MySQL with an alias that differs from the class name in case alone, `legal-consent:dispatch-notices` found nobody of that class, wrote to nobody, marked the version as sent and ended with a success, and the line under a release said that it reaches nobody. These subjects are found now, by the sweep and by the count.

  **Upgrade:** where such a map was registered with 0.60.1 or later, the versions published since are marked as sent. Run `legal-consent:renotify` for each version of the current major whose notice is still owed, and the next sweep serves the subjects without a proof.
- **A morph map no longer slows the notice sweep and the retention sweep down on MySQL.** Both look a subject up under its class name and under its alias, and MySQL used no index for the two in one condition, so it read every record of the document again for each subject. With a single class in the map and 60,000 subjects on record, counting the recipients of a notice took longer than ten seconds, and so did finding the records `legal-consent:prune` may delete, where either takes a fraction of a second without a map. Each spelling is looked up in the index on its own now, and both answer in less than a second again. PostgreSQL was not affected.
- **A change is no longer announced to a subject that has terminated the contract.** `legal-consent:dispatch-notices` wrote to everybody who had ever accepted the document, so whoever had ended the contract with `Consent::terminate()` was still told of its later changes, asked to agree to them or given a deadline to object. Where the termination had been declared in another language than the acceptance, the silence after such a deadline was booked as an agreement, and the gate took the subject for a party again. The sweep, its `--dry-run` and the number of people under a release now leave out whoever has terminated the contract, whatever language they did it in, and a notice already in the queue is not sent to them. Whoever accepts the contract again is told of its changes again. A subject whose silence had been booked after the termination still counts as a party, and is told of changes until the termination is recorded again.

  **Upgrade:** where a contract runs on for a while after `Consent::terminate()`, a change that takes effect in that time is the application's to announce to the subject. The ledger records when the termination was declared and not when the contract ends. The upgrade guide has a query that lists the agreements booked over a termination, and says how to record the termination again.
- **An objection to a deemed change counts in every language and against a corrected text.** An objection is recorded against the version in force in the language of the page, or in the default language where the call names none. `legal-consent:close-objection-windows` read only the objections in the language of the change, and passed over one whose version had no objection window of its own. So a subject who had objected in time was booked as having agreed where the page was in another language, or where a correction of the text had been published since the announcement. An objection keeps its subject out of the change now where it was declared since the announcement, and also before it where it names that version or a later one, in whatever language. One that answered an earlier change before its deadline keeps them out of the next ones as well, until they expressly accept that change or a later version. The banner and the re-consent form hid an open change from every subject whose last action was an objection, also from one whose objection had answered no change and whose silence was then booked as an agreement. These subjects are shown the change now.

  **Upgrade:** the ledger takes no correction, so an agreement booked over such an objection stays in it, and the objection before it is the evidence that its subject was not silent. The upgrade guide has a query that lists these rows.
- **Silence on one deemed change is no longer booked as an agreement to the next one.** Where a second deemed change was published while the first could still be objected to, `legal-consent:close-objection-windows` booked the silence on the first against the active version, and that was the second. The banner and the re-consent form then hid the second change from a subject who could still object to it, and no row was written for it after its own deadline. The row names the last version before the next deemed change now, so the second change keeps its window and gets a row of its own. Where the second change has the nearer deadline, silence on it is booked once the first can no longer be objected to, and until then the command names the version and the time it waits for.

  **Upgrade:** the ledger takes no correction, so an agreement an earlier release booked against the second change stays in it. The upgrade guide has a query that lists these rows, and says what to publish again.
- **Silence on a deemed change is booked once no language takes an objection to it any longer.** The languages of one version can have different objection deadlines, for example where a translation was published later. `legal-consent:close-objection-windows` booked the silence of a party in the first language at its deadline. What a party holds is read per document, so the banner and the re-consent form then hid the change from them in the other language as well, although its notice still offered the objection. The command waits for the last deadline of the languages published by then and names the one it waits for, so an agreement can be booked later than before.

  **Upgrade:** the ledger takes no correction, so an agreement an earlier release booked while the window of another language was open stays in it. The upgrade guide has a query that lists these rows, and says what to publish again.
- **An announced change keeps its notice when another one follows it.** The banner and the re-consent form showed the newest announced change of a document alone. Another deemed change or an info-only one published after it took an open objection window off both before its deadline, and with it the termination the notice had promised until the change takes effect. An info-only change lost its place on the banner the same way. Each announced change stays until its own date now. Whoever agreed to one change by silence and objects to the next keeps the termination of the first until that one takes effect. Two changes of one document that can both be objected to take two rows of the form, each with its own deadline. One objection answers both, and its confirmation says so.

  **Upgrade:** a published copy of the re-consent form gives two changes of one document the same key, so publish it again. An application that translated the package's screens into a language of its own adds `object_confirm_every_change` to the `ui.php` of that language.
- **A notice keeps a mail address in the letters of any script as it was typed.** Where the title of a document, a text of a change set or the contact of a third party held an address such as `privacy@exámple.com`, its dot became a look-alike character, and whoever copied it from the mail got an address that does not exist. The package breaks a web address in these texts so that no mail program links it, and it took only an address in ASCII for a mail address.

### Security

- **A text typed into a notice opens no web page from the mail, also where it holds an `@`.** The notices set the title of a document and the texts of a change set as text and break a web address in them, so that no mail program links it. That holds now for an address with an `@` behind `www.`, `http:`, `https:` or `ftp:` as well, and for one with characters in it that a browser or a mail program leaves out, such as a soft hyphen or a blank.

## [0.68.0] - 2026-12-21

### Added

- **The JSON API declares the JSON it takes and answers for a Frontline API gateway.** Each of its routes carries the declaration under the `frontline` key of its action, which `pushery/frontline-api-for-laravel` reads: the four routes that write take and answer `application/json`, and `GET /legal/status` answers `application/json`. Without it, a gateway in front of the API host takes only `application/vnd.api+json` on a route with a body and answers a JSON body with 415. An application without that package never reads the key, and one with it overrides a field under `frontline-api.routes`, by the name of the route. The page on recording consent shows the middleware and the settings for the gateway's host.

### Fixed

- **Two lines quote their value with the quotation marks of their language.** The English reason a publish is refused for a document without a title quoted its key as `':key'`, and the heading of the Dutch release dialog quoted the document as `„:document”`. They read `“:key”` and `‘:document’` now, like every other line of the two languages that quotes a value.
- **French and Italian write every apostrophe as `’`.** Some of their lines wrote `l'`, `d'` or `n'` with the straight apostrophe and the others with `’`, at times both in one dialog. The acceptance sentences in `wording.php` and the headings in `titles.php` were among the straight ones.

  **Upgrade:** the next version of a French or Italian document that takes its acceptance sentence or its heading from the package records them with `’`, and `legal-consent:publish` names the changed sentence when it publishes that version. A version published before keeps what it was published with, and no content hash changes. An application that wants to keep the straight form sets the sentence in `lang/vendor/legal-consent/fr/wording.php` or `lang/vendor/legal-consent/it/wording.php`, and a test of its own that compares a French or Italian line of the package needs the new character.
- **A title is linked inside its acceptance sentence whichever apostrophe the two write.** A source titled `Condizioni d'uso` is found in the Italian sentence *Accetto le condizioni d’uso.*, and a French title in its sentence the same way, so the link sits in the sentence instead of beside it, and the sentence keeps its own characters.

### Removed

- **The publish tag `legal-consent-migrations` is gone, and the migrations run from the package.** The umbrella tag `legal-consent` publishes the configuration, the views, the translations and the dialog script. `php artisan vendor:publish --tag=legal-consent-migrations` reports that there is nothing to publish and writes no file. An application that runs the migrations from the package notices nothing. One that keeps the tables in migrations of its own calls `LegalConsentServiceProvider::ignoreMigrations()` and copies the files from `vendor/pushery/legal-consent-for-laravel/database/migrations` under their own names, as the installation page describes. The opt-in tags `legal-consent-users-cache` and `legal-consent-backfill` stay as they are.

  **Upgrade:** copies published with the tag carry the names of the package's files and stay as they are. A migration a later release adds is copied from `vendor/pushery/legal-consent-for-laravel/database/migrations` into `database/migrations` under its own name, followed by `php artisan migrate`. A deploy script that publishes the tag can drop the call.

### Documentation

- **The pages say where the WireKit floor is named instead of repeating it.** The installation, user interface, legal texts and configuration pages, the Boost skill and the comment of the WireKit banner point to `suggest` in the package's `composer.json`, and `legal-consent:doctor` names the floor when the installed WireKit is older.

## [0.67.0] - 2026-12-18

### Added

- **`Placeholders::withBlocks()` names the placeholders a block may open on.** A block on any other name is no block then: its marks stay in the text and are refused, and `UnresolvedPlaceholders` names them in `unknown` by what their braces hold, `# shop.name` and `/ shop.name`. Without the list every name opens a block, as before.

### Changed

- **Two refusals and one note of `legal-consent:doctor` say what they prevent.** On a database driver without the proof-column or the freeze triggers, the migrations refuse with a message that ends "so this stops instead of going on without the trigger" (or "triggers"). The note on an unknown `ui.variant` says that a typo must not decide the view set without anyone noticing. A log alert that matched the old sentence needs the new one.
- **The WireKit views are chosen from WireKit 2.75.1 on.** A host on WireKit 2.75.0 or older gets the plain views until it updates WireKit, and the suggestion names 2.75.1.
- **`Placeholders` refuses double braces that hold no name.** `{{ shop name }}` stayed in the text as written and was published with its braces. It is refused now like a name that was not given, and `unknown` names it by what the braces hold, `shop name`.

  **Upgrade:** a text that holds double braces around words of its own, or a placeholder in three braces such as `{{{ shop.name }}}`, is refused until those braces are taken out.

### Fixed

- **`legal-consent:verify-ledger` says what to do in each case when the record-mac boundary is not stamped.** It told every installation to run the package migrations, which change nothing on one that has migrated: the boundary is stamped by the first consent recorded after migration `000031`, not by the migration. The warning now names both cases, as the chain-root warning beside it already did.
- **A value in an autolink of a Markdown text keeps the link.** `<{{ shop.url }}>` came out as `<https\://acme\.example>`, which CommonMark reads as text, because a backslash stays in an autolink as written. A value that completes an autolink now goes in as it is, as long as it holds no space, no brace, no backslash, no backtick and no `|`.

  **Upgrade:** a text with a placeholder between `<` and `>` renders a link where it rendered the address as text, so its HTML, its `content_hash` and its source hash change once.

### Documentation

- **The Boost skill puts `legal-consent:publish --all --only-missing --editorial` into the deploy script.** Its advice without `--only-missing` would have frozen a later change of a legal text as editorial on the next deploy, and the notice the change owes would never have gone out.
- **The configuration reference lists `LEGAL_CONSENT_TAMPER_KEY`**, the variable `tamper_evidence_key` reads.
- **The exit codes of `legal-consent:doctor` name every finding that fails it**: a document without a heading of its own or an acceptance sentence, a `concluded_by` that reaches nobody, a retention period or a confirmation window that gives no cutoff.
- **The retention page says that the sweep is off until it is switched on**, then runs daily on one server, and that a sweep started by hand is isolated with or without `--isolated`. The page on legal texts names the job `TranslateLegalDraft` that translates a draft on the queue.
- **The pages state what the package guarantees instead of how it is tested.** The README's quality bar, the WireKit floor on the user interface page and the advice on a queued translation say what holds for an application, and the picture of the release dialog shows the acceptance sentence a shop sets in `lang/vendor/legal-consent/en/wording.php` before its first release from the drafts store, as the page on managing legal texts asks.

## [0.66.0] - 2026-12-14

### Added

- **`Placeholders` knows blocks, values that are Markdown already, plain text and a preview.** A block `{{# name }} … {{/ name }}` keeps its content where `name` has a value and drops it with everything inside where the name was given without one; a placeholder in a dropped block is neither filled nor refused, and blocks may nest. `withMarkdown()` takes values written as Markdown, a list of return costs for example, which fill a Markdown text as written, line breaks included. `fillText()` fills a title as plain text, every value on one line and unescaped. `preview()` and `RenderPipeline::preview()` fill and render a text whose values are not all there yet, leave what is missing as written, name it, and carry no hash. A block whose name was not given is refused like an unknown placeholder, and so is a block mark without its partner, which `UnresolvedPlaceholders` lists in `unmatched`.

  **Upgrade:** nothing for a text without block marks. A text that holds `{{#` or `{{/` before a name as words of its own is now read as a block, and refused where the mark has no partner.
- **`TenantContext::acrossTenantsUsing()` registers a frame around the erasure of a subject, for an application that binds each transaction to its tenant in the database.** `Consent::forget()` reaches a subject's rows in every tenant, and a row level security policy on `tenant_id` hid the rows of every other tenant from it, so they went on naming the person without an error. The erasure now runs inside the frame, where the application lifts its binding for this work alone, and `TenantContext::acrossTenants()` runs an application's own reading of a person's rows the same way. A frame that returns without running the work is refused with a `LogicException`. Without a frame the erasure runs as before.
- **`legal_notice_attempts` and `legal_subject_tokens` carry the tenant in `tenant_id`, so a policy on the tenant covers every table that names a subject.** Migration `0001_01_01_000044_carry_the_tenant_on_every_table_that_names_a_subject` adds the column, and `0001_01_01_000045_name_the_tenant_of_the_rows_already_stored` fills it for the rows already stored: an attempt takes the tenant of its version, a token the tenant of the ledger rows that carry it. The package writes it on every row from then on.

  **Upgrade:** `php artisan migrate` runs the two new migrations. An application that keeps the package's migrations in its own `database/migrations` copies both files from `vendor/pushery/legal-consent-for-laravel/database/migrations`, because publishing the migrations again writes each of them a second time under a new date.
- **`cache.state_store` names the store the marker of a queued translation lives on.** The editor writes the marker before it queues a translation, and while it stands a second press of Translate queues nothing. The marker lived in the default store, where the `cache:clear` or `optimize:clear` of a deploy took it, and a press after the deploy queued a second translation of the same draft, which a translator that bills per call is paid for. `LEGAL_CONSENT_STATE_STORE` names a store of its own, and unset the marker stays in the default store.

  **Upgrade:** nothing. A published config file gains the key through the merge of the service provider; set it where `translation.queue` is on.

### Fixed

- **A version loaded without its key, version or locale counts its evidence before it is deleted, and resolves its notice mode, where the host holds Eloquent strictly as well.** The guard against deleting a version in evidence read the three columns the ledger snapshots name it by off the model, and `noticeMode()` read `notice_mode` and `requires_reconsent` off it, which `Model::shouldBeStrict()` refuses with a `MissingAttributeException` on a row loaded through a narrower select. The guard now reads the three from the version's own row where they were not loaded, for the count and for the names its refusal gives, which also checks the second link for a version loaded by its id alone, and `noticeMode()` resolves a row loaded without either column as a legacy row.
- **A published document and a published version carry their source version.** `PublishedDocumentReader` and the cache of enforceable documents selected their columns without `source_version`, so the version as the source counts it came back empty, and an application that runs Eloquent strictly failed on it. The cache key moves to `legal:enforceable:v4`, so no row of the old shape is read, and `outstanding()` names `source_version` among the attributes it guarantees, which the documents of `Consent::fake()` carry as well.
- **After a migration of the package fails on MySQL or MariaDB, the session gets its own lock wait back.** The three seconds a migration bounds it to went back only when a migration ended, and now they go back as well when the next migration starts or the command ends.
- **`TableLookup::qualified()` counts a table as `exists()` does.** A view, a sequence or an index under the name of a table no longer gets that table's schema in front: its name comes back unchanged, as for a table no query finds, so a schema lookup or an `ALTER` meant for the table never reaches another relation.
- **`legal-consent:doctor` names a session time zone that stands no whole number of minutes from the application's in seconds.** A zone set as an interval or a POSIX offset can stand seconds away, and the doctor named one a second ahead `0 hours` and one 90 seconds behind `1 minute`. It says `1 second before` and `90 seconds after`; a shift in whole hours or whole minutes reads as it did.
- **`legal-consent:close-objection-windows` counts a later version of the same major as held.** The sweep closes the window of a version after a correction of it has been published, and it read a subject who holds the correction as one who holds an older text. A subject who accepted the correction, at registration for instance, counted as owed a notice, so every run failed and the window stayed open. While it stayed open, every run deemed each bound party once more, because a deemed acceptance is recorded against the active version. A subject who holds the version whose window closes, or a later one, is passed over, as the objection banner already passes them over, and a window held open only by such subjects closes on the next run. Deemed acceptances a run wrote twice stay in the ledger, which is append-only.
- **An erasure counts and signs again only the rows it re-linked.** A row of the subject with no token, or an empty one, which the package never writes, belongs to no chain the re-link walks and keeps its link. `ConsentManager::forget()` counted it in `rechained` all the same and recorded a fresh MAC for it. It is left out of both: `rechained` counts the rows whose link was recomputed, and such a row gets no MAC that would vouch for a link nobody checked.
- **The ledger events reach their listeners once the row they carry is committed.** `legal-consent:close-objection-windows` writes each deemed acceptance under the subject's lock, inside a transaction, and `ConsentRecorded` reached its listeners there, before the row was committed: a queued listener could look for a row that did not exist for it yet, and a run that rolled back had announced the acceptance all the same. `ConsentRecorded`, `ConsentWithdrawn`, `ConsentObjected`, `ConsentTerminated` and `ConsentConfirmationRequested` implement `ShouldDispatchAfterCommit`, as `LegalDocumentPublished` does. A write outside a transaction is announced at once, as before, and one inside a transaction of the application's own when that transaction commits.

  **Upgrade:** a listener of these events runs once the row it is told about is committed, also where the row was written inside a transaction, so an exception it throws leaves the row in place. It no longer rolls back a deemed acceptance of `legal-consent:close-objection-windows` or a transaction of the application's own.

### Documentation

- **The configuration reference says what `LEGAL_CONSENT_ALLOW_UNSAFE_LINKS` does with a spelling that names neither on nor off.** It said anything unparseable leaves the switch off, while such a spelling stops the boot with an error that names the variable. The page now says so, and names `(true)` and `(false)`, which switch it, and `empty`, `(empty)`, `null` and `(null)`, which leave it off like a missing line.

## [0.65.0] - 2026-12-06

### Added

- **`legal-consent:doctor` says when nothing runs the retention sweep, and when nothing hears it.** While no entry of the scheduler runs `legal-consent:prune`, consents and notices past `retention_after_end` are never deleted, and the doctor now says so. Once an entry runs it, the doctor says so while the heartbeat of the sweep reaches only the `NullMonitor`, because a sweep that stops then goes unnoticed. A scheduler that cannot be read, such as one stopped by a `schedule.minute` outside 0 to 59, is named with its reason. None of the three fails the command, because a sweep that runs from a cron line or a job is fine and the doctor cannot see it.

### Changed

- **The WireKit views are chosen from WireKit 2.75.0 on.** A host on WireKit 2.74.1 or older gets the plain views until it updates WireKit, and the suggestion names 2.75.0.

### Fixed

- **The WireKit banner names each kind of change on its own.** The re-consent countdown, the info-only notice and the objection window each stood as a region named "Legal notices", so with two kinds at once a list of landmarks showed two entries nobody could tell apart, which axe reports as `landmark-unique`. They are named "Legal notices: consent needed", "Legal notices: for information" and "Legal notices: objection period" now, in all seven languages. The plain views hold every kind in one region and are unchanged.

  **Upgrade:** nothing for an application that renders the package's views. A published copy of `wirekit/consent-banner.blade.php` keeps the one name until it takes the keys `banner_label_reconsent`, `banner_label_info` and `banner_label_deemed`.
- **The plain views say that a link opens a new tab, and every screen says that an action is still running once it has run for a second.** Each link of the plain views that opens a document in a new tab names a hidden sentence as its description, in the language of the page, where WireKit's link adds "(opens in new tab)". The consent settings, the re-consent form and the two admin screens carry a status region of their own that says "Working…" after a second of waiting, because the `aria-busy` of a button reaches no screen reader. On the WireKit screens the kit says it for every button with `loading-target`, and the region covers the two actions without one, the release of a whole document and the re-consent submit. In the plain views the line carries the class `legal-consent-busy` inside `legal-consent-busy-status`, for a host that styles them.
- **An installation updated from an early release names two of its indexes and the default of `source_driver` as a fresh one does.** Migration `0001_01_01_000043_give_an_updated_install_the_index_names_and_the_default_of_a_fresh_one` renames the index over `legal_consents (document_key, document_major_version, action)` and the one over `legal_documents (key, locale, is_active, enforce_from)` where they stand under the names Laravel generated, with or without the table prefix, or under the name a release gave before these names took the prefix. On PostgreSQL and MySQL it sets the default of `legal_documents.source_driver` to `markdown`, the default of a fresh installation. A fresh installation is left as it is. SQLite keeps the default it has, because changing it there rebuilds the table and drops the triggers that guard its proof columns; no row the package writes reads that default, since every published version names its source.

  **Upgrade:** `php artisan migrate` runs the new migration. An application that keeps the package's migrations in its own `database/migrations` copies the file from `vendor/pushery/legal-consent-for-laravel/database/migrations`, because publishing the migrations again writes each of them a second time under a new date.

## [0.64.0] - 2026-12-01

### Added

- **A query over people can be narrowed to their standing on a document.** `ConsentGate::whereStanding()` keeps the people whose ledger reads that way, by the same rules `standingFor()` folds it with, on PostgreSQL, MySQL and SQLite: `$gate->whereStanding(User::query(), 'terms', ConsentStanding::Outdated, majorInForce: 3)` lists everybody who holds a major of the terms below 3. `ConsentStanding::of()` names the standing of one entry that `standingFor()` or `standingsFor()` read, so a list filters its consent column by the same words it shows: `None`, `Ended`, `Pending`, `Outdated` and `Current`. Which major counts as in force is the caller's to pass. The recording guide has a section on it.

## [0.63.1] - 2026-11-28

### Security

- **The notices go through the queue encrypted.** `ChangeNotification` implements `ShouldBeEncrypted`, so `DeemedConsentNotice`, `LegalChangeInformational`, `ReconsentRequired` and every class `notice_mail.notification.<mode>` names put their job into the queue, Horizon and `failed_jobs` encrypted with the application key. The job names the recipient and the document it is about.

  **Upgrade:** a worker decrypts with the `APP_KEY` of the process that queued the notice, so workers and web nodes share one key, as every encrypted Laravel job requires. A notice queued before the update is still read.

## [0.63.0] - 2026-11-28

### Changed

- **The two hourly sweeps run at minute 23, and a host chooses the minute with `schedule.minute`.** `legal-consent:dispatch-notices` and `legal-consent:close-objection-windows` ran at minute 0, when every task that runs each minute or every five, ten or fifteen minutes is due as well, and each due task starts a process of its own. A host that spreads its tasks over the hour sets the minute in `config/legal-consent.php`. A value that is no whole number from 0 to 59 stops the scheduler with a message that names the key.

  **Upgrade:** nothing is required. To keep both sweeps at minute 0, set `schedule.minute` to `0`.

## [0.62.1] - 2026-11-27

### Fixed

- **A migration that finds its ledger table no longer takes an interrupted one for complete.** On MySQL a `migrate` that stopped between creating `legal_ledger_markers` or `legal_consent_record_macs` and creating its index left the table without it, and the next run skipped the table and recorded the migration as done. Without the unique index on `name`, a second marker of one name could stand beside the first. Where the table already stands, migrations 000024 and 000031 now check for the index and stop with a message that names the table and the way to repair it. A table that carries the index, under any name, passes as before.

  **Upgrade:** an installation whose migrations ran through has nothing to do. One whose `migrate` stops at the message adds the index it names, or drops the table if it holds no row, and runs `migrate` again.

## [0.62.0] - 2026-11-26

### Changed

- **`LEGAL_CONSENT_ALLOW_UNSAFE_LINKS` set to a spelling that says neither on nor off stops the boot.** A value such as `ture` kept unsafe links refused. The boot and `config:cache` now stop with an `InvalidArgumentException` that names the variable, the value as written and every spelling for on and off. A missing or empty line and `empty`, `(empty)`, `null` and `(null)` keep unsafe links refused, as before.

  **Upgrade:** a host whose `.env` gives the variable another spelling corrects it, or deletes the line to keep unsafe links refused.
- **The WireKit consent settings stand each group in a card with its head.** The contracts, the documents taken note of and the consents each sit in a card whose head carries an icon, the group's heading and a sentence on what the group holds, in all seven languages (`contracts_description`, `acknowledgements_description` and `consents_description` in `ui.php`). Each group stays a `section` named by its heading, at the level it had. A host that published the WireKit views keeps its copy and can take the cards from the package's views.
- **The WireKit views are chosen from WireKit 2.74.1 on.** A host on WireKit 2.74.0 or older gets the plain views until it updates WireKit, and the suggestion names 2.74.1.

### Fixed

- **The release dialog names its choice as a heading.** "How it is released" stood as plain text right above the first option of the WireKit view. It is now a heading of the third level inside the legend of its group, with space before the options, so the group keeps its name for a screen reader.
- **The withdraw action of a consent in the WireKit settings view stays inside a narrow card.** Where the title and the action do not fit on one line, the action moves onto a line of its own instead of running out of the card.

### Documentation

- **The requirements name the versions the package is tested on.** PHP 8.4.27, 8.5.x and 8.6.x, PostgreSQL 18.7 and MySQL 8.4.13, in the README and on the start page of the documentation.

## [0.61.0] - 2026-11-23

### Changed

- **`LegalConsent` and `LegalNotice` keep `subject_token` out of `toArray()` and `toJson()`.** The pseudonym ties the records of a subject together after an erasure, and a serialized consent or notice handed it to every log line, queued payload and API answer that printed the model. It stays readable as an attribute, and `makeVisible('subject_token')` brings it back where an application needs it in a serialization.

### Fixed

- **The commands print values as they stand.** Symfony's console formatter read a part of a value that looks like a style tag as styling and dropped it, in an exception message, the heading of a document or a value of the configuration. The colored markers of `legal-consent:doctor`, `legal-consent:status` and `legal-consent:changes` keep their colors.

## [0.60.2] - 2026-11-22

### Documentation

- **The examples of the Boost skill set every variable they read.** The examples for a double opt-in, for recording an acceptance and for a test read `$user`, `$context`, `$locale` or `$shownHash` without setting it, so code copied from them stopped at its first call. Each now sets what it reads, the shown fingerprint from the `legal_terms_hash` field the form renders.

### Fixed

- **The badges of a language in the overview of legal texts stand side by side without a frame.** The whole cell was one link around its badges, and a host that marks its links drew it as a rounded frame that made each cell read as a field. The first badge of a cell, the state of the review or "not written", is now the link to the editor and carries the name the cell carried, and the other badges stay plain.
- **The key line of the legal texts screen explains no state with its own word.** It read "Draft = Draft" and "Reviewed = Reviewed" beside the states whose short form differs from their wording, and on a phone it took four lines. A state whose short form is its wording now has no entry, in every language, and the two sentences under the key line explain the review states as before.

## [0.60.1] - 2026-11-21

### Documentation

- **The package description fits a search result.** The description in `composer.json`, which Packagist shows as the description of the package page, ran past the roughly 160 characters a search result shows, so the result cut it off mid-sentence. It now says what the package does within that length.

### Fixed

- **A subject keeps its consents, its erasure and its chain when the application registers a morph map later.** Rows written before the map stand under the class name and cannot be rewritten, since `subject_type` is part of every row's hash. The package read a subject under `getMorphClass()` alone, so the gate asked an account again for what it had accepted, `Consent::forget()` left the older rows with their IP address, and a consent after the map opened a second chain. Every reader now takes both spellings as one subject: the gate, the history, `Consent::forget()`, the notice sweep and its attempts, the objection windows and the retention sweep. A consent after the map continues the chain under the token the first row carries, and `legal-consent:verify-ledger` reads the two spellings as one subject.

## [0.60.0] - 2026-11-20

### Added

- **The re-consent banner says what changed and by when.** It repeats the headline of the version's change description and states the date to agree by in the sentence the notice uses, "Please agree by July 26, 2026 — otherwise continued use will be restricted from that date." Both come from the server, so the WireKit banner names the date where the countdown beside it does not run. The deemed-consent banner writes its objection deadline the way its notice does, and the info-only banner repeats the headline as well. `ConsentBanner` hands its views `headline` on every row, `agree_by` on a re-consent row and `object_by` on a deemed-consent row; `objection_date` keeps its ISO date for a program that reads it.
- **The settings say since when a document is held.** Each held row reads "since March 25, 2026" in the language of the screen, and names the version it was accepted at where a later version of the same major is on screen, "since March 25, 2026 (v2.0.0)". A withdrawn consent shows no date. `ConsentPresenter::settingsFor()` hands the line to the views as `held_since`.

  **Upgrade:** a view published before this release shows neither line; publish the views again. A published `ui.php` needs `held_since` and `held_version_since`.

### Changed

- **The banner shows a version as quiet text, as the settings do.** On these screens a badge is a state, and a version drawn the same way read as one more. The WireKit settings view rendered without Livewire draws its versions that way now too, as its Livewire twin already did.
- **The WireKit views are chosen from WireKit 2.73.0 on.** The automatic choice took them from 2.70.0, while the development constraint, and with it the lane with the lowest dependencies, had moved to 2.73.0, so 2.70 to 2.72 were never proven. A host on such a release gets the plain views until it updates WireKit, and the suggestion names 2.73.0.

### Documentation

- **A call the pages write with arguments runs as written.** A few pages named an instance method in the form `Class::method($argument)`, which PHP refuses as a static call. They write it through the container now: `app(Class::class)->method($argument)`.
- **The descriptions of the documentation pages fit a search result.** Each page that described itself in more than about 160 characters says first what it answers, within that length, so a search result shows the description whole.
- **The page on managing legal texts says where the marker of a queued translation lives and what loses it.** The marker that disables Translate while a queued translation runs, and that carries the reason of a failed run to the editor, stands in the default cache store for up to an hour. A store that evicts it, a `cache:clear` or `optimize:clear` that flushes it, or a restart without persistence loses it, and the editor then offers Translate again while the first job still runs, so a translator that bills per call is paid twice. The page and the Boost skill name the stores that keep it: the database store, or Redis with `maxmemory-policy noeviction` and `appendonly yes`, and Memcached only with `-M`.
- **The installation page names the engines every database path is tested against, and promises nothing beyond them.** It closed on the claim that the package therefore runs on Laravel Cloud without further setup, a platform it has never been verified on. It says now that PostgreSQL and MySQL 8.4 are the engines Laravel Cloud runs, and the page on the user interface names the bundled locales without the same stock phrase.
- **The Boost skill says how the migrations reach the application.** It named the tag that publishes them and left out that the package goes on loading its own files. It says now that the copies keep their file names, so `migrate` runs each migration once, and that `ignoreMigrations()` in a service provider leaves them to the application alone.
- **An example that imports classes imports every class it names.** Three examples on the pages on recording consent and on testing carried `use` lines and still named `User`, `Validator`, `CreatesNewUsers` or `Model` without one, so the example pasted into a file of the application asked for that class in the file's own namespace. They import each class now.

### Fixed

- **A failed notice is counted without ending the transaction of the application on PostgreSQL.** When two attempts to record the first failure of the same notice met, the second insert ran into the unique key, and on PostgreSQL that aborted the transaction the application had open, so its next statement failed. The insert now runs behind a savepoint, and the second attempt adds its failure to the row the first one wrote.
- **A notice asking for renewed agreement names its document.** Its subject, its heading and its first sentence said "terms of use" for every document, so the notice for a second contract, a data processing agreement for instance, called it the terms of use, in the mail and in the proof of the notice. The three lines of `notifications.contract` name the document's title now, in every language of the package, and `heading` takes `:title` as the subject and the first sentence already did.
- **Every notice calls its button a button.** Under the reason a notice arrived, the mail said "Use the link above if you want to act", while the action above it is a button. `common.no_reply` says so now, in every language of the package.
- **The dialog of "Save and publish" writes the dates of an objection window as a reader writes them.** It wrote them as ISO dates, and at the width of the dialog the last one broke at its hyphen, "2027-" on one line and "03-25" on the next. Each date reads the way the notices write it now, "March 25, 2027" on an English screen and "25. März 2027" on a German one, and stays on one line, in both views. A language without a long date format keeps the ISO date, as the notices do.
- **The WireKit overview of the legal texts opens without a double gap under its heading.** Its status region stays in the page so that a release is announced, and while it held nothing it still took a gap of the stack, so the space under "Legal texts" was twice as tall as the others. It is visually hidden while empty now, as the regions of the editor and of the consent settings are, and in view again with a status in it.
- **The sentence on the languages a release leaves out has a form for one language.** "This release leaves out de. They keep the version already published in them" spoke of one language as of several. The line has a form for one language and one for several now, in every language of the package, and the overview picks it by the number of languages it leaves out.

  **Upgrade:** a view of the overview published before this release prints the line with `__()` and shows both forms; publish the views again. A published `ui.php` keeps its single sentence for any number until it is given both forms.
- **The three scheduled commands run once at a time also where nobody passed `--isolated`.** Laravel takes a command's isolation lock only where the option is set. The package's own schedule passes it, but a host that schedules `legal-consent:close-objection-windows`, `legal-consent:dispatch-notices` or `legal-consent:prune` on a line of its own, or starts one by hand, could start a second run beside one under way, and two runs of the notices could notify a subject twice. Each command sets the option itself now, and a second run ends at once with the line Laravel prints for it.
- **A tenant id longer than 64 characters is refused by name.** The package keeps the tenant in a 64-character `tenant_id` column, while an application's tenant table may hold its key wider. Such an id reached the first write unchecked: PostgreSQL and MySQL refused it with a driver error naming a column, and SQLite kept it. The tenant context now refuses it where it is resolved, with `Pushery\LegalConsent\Exceptions\TenantIdTooLong`, which names the resolver and the length.
- **A document whose key is made of digits keeps the retention period of its own.** PHP stores a key such as `2024` as an integer, and `legal-consent.retention_by_document` was read under string keys only, so such a document fell back to `retention_after_end`, and `legal-consent:prune` could delete its proof before its own period ended. The prune also binds the document keys as text now, which a PostgreSQL ledger needs for a key made of digits.
- **The plain consent checkboxes draw the asterisk their line explains.** The line under the boxes, "* Required", stood in both views, while the asterisk on a required box came from WireKit's checkbox alone, so the plain view explained a mark none of its boxes carried. A required box carries the asterisk in the plain view now as well, hidden from a screen reader, which hears "required" from the box itself.
- **The plain editor marks the required fields of a release with an objection window, and its release dialog takes the focus.** The three dates and the regime said "required" to a screen reader alone, while the WireKit view draws the asterisk of a required field beside each label; each label of the plain form carries it now. The dialog "Save and publish" opens took no focus in the plain view, so the focus stayed on the button that was pressed and nothing said that a dialog had opened below it. It moves into the dialog now, as WireKit's modal moves it.

  **Upgrade:** a published `consent-checkboxes` or `livewire/legal-text-editor` view keeps the old markup; publish the views again.
- **The overview of the legal texts names its grid apart from the screen.** The scroll region of the grid carried the words of the screen's heading, as the section around it does, so a screen reader's list of landmarks held two regions under one name, in both views. The region is named for what it holds now, "State of each text per locale", from the new line `admin_grid_label` in every language of the package. The WireKit view also no longer puts an `aria-label` on a state badge: a badge is an element without a role, which ARIA does not let anybody name. The badge says its state in its text, with the long form in its `title`, as the plain view does.

  **Upgrade:** a published `livewire/legal-text-manager` view keeps the old names; publish the views again.
- **The plain editor hands the focus back to "Save and publish" when its release dialog closes.** The dialog leaves the page with the render that closes it, by its Cancel or by the release it confirms, and the focus inside it fell to the page's `<body>`, so a keyboard user had to find the place again. The button takes the focus back once the dialog it opened is gone, as WireKit's modal hands it back to the element that opened it.

  **Upgrade:** a published `livewire/legal-text-editor` view keeps the old markup; publish the views again.
- **An ordered list whose `start` ends in a line break counts from 1.** The sanitizer kept such a value, digits followed by a line feed as a document written in HTML can carry them, as if it were a whole number. It holds the value to the digits alone now, as it holds every other value that is no whole number.

## [0.59.0] - 2026-11-13

### Added

- **A line under the consent checkboxes says what the asterisk means.** As soon as one listed document is required, "* Required" stands under the boxes, in both views and in every language of the package (`legal-consent::ui.required_legend`). A screen reader hears "required" from the box itself, so the line is hidden from it.

### Changed

- **A change notice opens with a heading, lists what changed, and sets its date in bold above the button.** Every line of the notice stood as a paragraph of the same size, the entries of a change description among them, and the re-consent and the information-only notice named their date below the button. The notice opens with a heading now that names what changes, "Our terms of use are changing" in the re-consent notice, lists the entries with what happened to each in bold, and sets the date to agree by, to object by or from which the change applies in bold right above the button. The proof row records these lines as the mail shows them, so a notice sent from this release on has a different `notice_body` and hash than one sent before, and a row already written keeps its own. Each notice has a new `heading` line in its catalog, which a catalog published before this release takes from the package.
- **The change notices render with the package's theme by default.** It starts from the application's own mail theme and sets the notice's text a shade darker than the note under it on why the mail arrived, which is smaller and lighter. `notice_mail.theme` set to null renders with the application's theme alone, and a published configuration keeps the null it carries until `legal-consent::mail.theme` is set there.
- **The WireKit views draw their secondary actions as filled buttons.** Ten actions of the consent checkboxes, the consent settings, the legal text editor and the re-consent form had an outlined surface, a border without a fill. They are filled now, in the neutral intent where they named none, so they do not draw as dark as the primary action beside them. "Cancel" in the dialog that releases a legal text had no surface at all and is filled as well.
- **The WireKit views leave the surface of their buttons to WireKit.** No button sets `surface` any more: WireKit fills a button by default, and an application that sets `wirekit.components.button.surface` gets its own surface on these buttons as well. The rank of an action comes from its `intent`, and the dialog's "Close" names the neutral one.
- **The banner's actions are buttons.** "Review now" and "Review or object" in the WireKit banner were text links. They are filled buttons now; the link that opens an informational document stays a link.

### Fixed

- **The theme `legal-consent::mail.theme` adds to the application's mail theme instead of replacing it.** Laravel inlines one stylesheet into a mail, and a theme named on a message takes the place of the application's. The theme carried a handful of rules and nothing else, so a notice sent with it went without the spacing and the button styles of Laravel's theme. It starts from the theme `mail.markdown.theme` names now. A copy published before this release is still that stylesheet alone, and the package's takes its place once the copy is deleted.
- **In the WireKit settings a version is quiet text, and a badge is a state.** The version of each contract and acknowledgment stood in a badge of the same shape as the consent's "Given" and "Not given", so the state read as one more version. The version is small muted text beside its title now, and the badges on the screen are states only. The plain views already wrote the version as text.
- **"Release all locales" is off while every language is live as drafted.** The button stayed armed after a release, and pressing it again re-published every language under the version it already had and reported that as a release. The overview turns it off and names the reason below it, and the release action refuses the same state, also when it is asked for from a page loaded before the last release. The reason is the new case `BlockingReason::NothingToRelease`, translated in every language of the package; a `match` over the enum without a default arm needs it.
- **"Release all locales" stands at the end of its row in the legal text manager.** The control has a row of its own below its document, because on a phone it stood past the visible edge of the grid, and in that row it stood at the start. It stands at the end now, in both views, and on a phone at the right edge of what is visible of the grid.
- **A consent's action stands at the end of its row in the WireKit consent settings.** "Withdraw", "Give" and the badges that take their place stood under the consent's title, because the row was a vertical stack. The title and its action share one line now, and a long title wraps beside the action.

## [0.58.0] - 2026-11-11

### Documentation

- **The documentation shows the screens and the notice it describes.** The page on recording consent shows the registration checklist, the page on change descriptions shows the notice mail with its lines, the worked example of an active re-consent shows the banner during the grace period and the form the gate redirects to after it, and the page on the user interface shows the settings with a consent to withdraw. Each image is rendered from the package itself, nothing in it drawn by hand.

### Fixed

- **The lists of the plain views are announced as lists.** An application stylesheet such as Tailwind's Preflight takes the markers off every list, and VoiceOver on iPhone and iPad reads a list without markers as plain text, saying neither that its entries form a list nor how many there are. The eleven lists of the banner, both settings screens, the re-consent form and the text manager carry `role="list"` now. The WireKit views build the same places without a list.
- **An e-mail address in a value somebody typed keeps its characters in the notice mails, such as the contact of a party a change item names.** The notice mails set the headline and the impact of a change and every typed value as text, the contact of a party included, and they wrote the dot of a domain with a look-alike character so that no mail program would link it. An e-mail address came out with that look-alike too, so a mail program did not offer it as an address and a copy of it was not the address that was typed. An address now stays as typed; a web address and a network path are still broken as before.
- **The two countdowns of the WireKit consent banner stand still.** The countdown to a re-consent and to the end of an objection window updated themselves every 30 seconds beside the page a reader was reading, with no way to stop them (WCAG 2.2.2). Both are `static` now: the time is worked out once as the page loads, and each still turns to its expired text at the deadline. **Upgrade:** the WireKit views need `pushery/wirekit` 2.70.0 or newer, the release whose countdown can stand still. Below it, `ui.variant` on `auto` serves the plain views. An application that published the WireKit views adds `static` to both countdowns of `consent-banner.blade.php`, or publishes them again.

## [0.57.0] - 2026-11-08

### Fixed

- **A rollback no longer deletes the evidence the consent ledger is verified against.** Three migrations add a column or a table only where it is missing, and their `down()` dropped it unconditionally, so `migrate:rollback` could take with it what an earlier install had already filled: the chain's markers and root proofs (`0001_01_01_000024`), the record MACs and their boundary (`0001_01_01_000031`), and the record of when a subject was erased (`0001_01_01_000019`). None of it can be rebuilt without the key and the ledger as it was written. Each `down()` now refuses with a `RuntimeException` that names what it would delete, while any of it holds data, and rolls back as before over empty tables.

  **Upgrade:** nothing to do. A rollback that has to remove that evidence is done by hand after exporting the ledger.

### Security

- **A document title somebody typed reaches the change notices as text.** The notices are Markdown mails, and a title written as `[Terms](https://…)` arrived as a real link in every line that names the title: the introduction of the deemed-consent notice, and any line of a published catalog that uses `:title`. The title is now set as text: its Markdown stays characters, and a web address in it is written so that a mail program does not link it. A line that names no title is sent and recorded exactly as before.

  **Upgrade:** nothing to do. A line that names the title is now an `HtmlString` on the `MailMessage`, and the delivery proof records it as the HTML the mail carries, as it already did for every `Htmlable` line.

- **What the operator typed into a change description, and the declarant a notice names, reach the change notices as text.** The headline, the impact and every field of an entry (the subject, the detail, and the party's name, location, purpose and contact) are typed by the operator, and the declarant's line comes from the configuration or, through `ResolvesNoticeIdentity`, from a tenant. The notices are Markdown mails, so a value written as `[Support](https://…)` arrived as a real link, and a contact address was linked by the mail program. Each value is now set as text, the way the title is: its Markdown stays characters, and an address stays unlinked.

  **Upgrade:** nothing to do, unless a change description relied on Markdown, such as bold text or a link: it now reaches the notice as the characters it was typed with. A test that reads the lines of a change notice meets an `HtmlString` on every line of the description and on the declarant's line.

## [0.56.1] - 2026-11-08

### Fixed

- **The buttons of the WireKit editor stand apart from the editor, and the preview reads as something that opens.** The buttons under the editor sat directly on its lower edge, because the element that holds both set no gap between them; it is a stack now. The folded preview was a line of text with its chevron at the far edge of the page. It is an accordion now, in the kit's frame, and a preview the reader opened stays open across a save.

  **Upgrade:** a host that published the WireKit editor view publishes it again.

## [0.56.0] - 2026-11-07

### Added

- **`legal-consent:draft-from-source --replace-unchecked` replaces the draft of a text nothing is published of.** `--refresh` keeps such a draft, because without a published version nothing tells an edit from the import, so a change to the source of a text still waiting for its first release reached no draft. With the option, whoever runs the command declares that nobody edited those drafts: each is replaced with the text of the source, not marked reviewed, and named at the end of the run. A draft that differs from its published version is kept as with `--refresh`, and `--dry-run` names what the option would replace.

### Fixed

- **The release control of the admin grid stays in view when the grid is scrolled sideways.** On a phone with many locales the release row spans a grid far wider than the screen, and a reader who scrolled to the last locale scrolled the control away. The row now holds its content at the visible edge, in the plain and in the WireKit view.

  **Upgrade:** a host that published either admin view publishes it again.

- **The release dialog of the WireKit editor sets each label apart from its value.** The summary under the modes was a bare description list, so under Tailwind's reset its labels and values stood at one size and one weight, one under the other, and the part that says what a release does read as a single column of words. It is WireKit's data list now: the label small and muted, the value beside it, and space between two entries, on a phone as on a desktop. The plain views stay unstyled, as they are throughout.

  **Upgrade:** a host that published the WireKit editor view publishes it again.

## [0.55.0] - 2026-11-04

### Fixed

- **A numbered list that goes on after a table, a paragraph or a quote keeps its number.** CommonMark writes such a list as `<ol start="3">`, and the sanitizer kept no attribute on `ol`, so the list started again at 1. `start` is now kept on `ol` when it is a whole number of at most nine digits, the most CommonMark reads as a list marker, and stripped otherwise. `LegalHtmlSanitizer::allowedAttributes()` names it.

  **Upgrade:** the renderer's fingerprint moves with the allowlist. `legal-consent:check-drift` reports a published text that holds such a list as a change of presentation only, and `php artisan legal-consent:rerender <key> <locale>` freezes it again without a materiality decision. A text without one renders as before and is not reported.

- **A linked cell of the legal text overview carries the text it shows in its name.** With `admin.editor_route` set, each cell is a link, and its `aria-label` named the document, the language and the states in their long form, while the link reads the short form: a cell showing "None" was named "Edit Terms of Use (English) — Not written". That breaks WCAG 2.5.3 (label in name), and axe-core reports it as `label-content-name-mismatch` from 4.14 on. The name now begins with the short forms the cell shows, in their order, followed by the sentence as before, in both views. The new key `ui.admin_cell_name` (`:shown — :name`) holds the punctuation between the two; published translations without it fall back to the package's line.

## [0.54.0] - 2026-11-03

### Added

- **The editor asks before unsaved changes are left.** In the WireKit views a changed text shows WireKit's unsaved hint beside **Save**, and leaving the page asks first, in WireKit's dialog for a link inside the application and in the browser's own question for a reload or a closed tab. Only a save or a discard counts the text as saved, so another button's request, which sends the text along without storing it, does not. The release form with an objection window counts its class and its two switches until the release went through.

  **Upgrade:** a host that published the WireKit editor view publishes it again.

- **`legal-consent:status` and `legal-consent:review` put a release together on the command line.** `status` lists every document by language with its heading, its kind, how far its text is and the version in force, and under each document the publish command for the languages that are ready, in the mode of its kind, with the reason and the next command for every other. `review` signs drafts off as reviewed, the editor's button for the shell, after a question that names the document, the languages and the version; `--by=` names who reviewed them and `--force` skips the question. A publish that meets an unreviewed draft says so, with the command to run, rather than reporting no document found.

- **`legal-consent:draft-from-source --refresh` carries a change in the repository over to the drafts.** An application that goes on writing its texts as Markdown and reviews, translates and releases them in the admin area had no way to bring a changed file into the editor: the import keeps every draft it finds, and the draft of the source language cannot be discarded. `--refresh` replaces a draft with the text of the source when the draft still says what its published version says, a difference in rendering alone included, and keeps and names one that was edited in the admin area. A replaced text waits for a review again and nothing is published. `--dry-run` names what a run would draft and replace, and writes nothing.

- **What a release freezes is named before it runs.** `legal-consent:doctor` names every registered document whose heading would be its key or comes from another language, and every one that would ask for the generic acceptance sentence or has none at all, per language. `legal-consent:publish --dry-run` names the heading and the sentence of each version, and the dry run and the real run warn when a version asks for the generic sentence. The editor's release dialog names the heading and the sentence, the overview's release the heading of each language, and `legal-consent:draft-from-source` prints the title and the sentence a Markdown source carries in its front matter as lines for the translation files, which the drafts store reads instead.

- **`ConsentAction::label()` names a ledger action in the reader's language.** A screen that showed what an account did with a legal text had only the raw value, `re_accepted` in every language, because no catalog carried a word for it. The names of all eleven actions are in the seven catalogs under `ui.actions`.

### Changed

- **The release form with an objection window lays its fields side by side.** The three dates stand on one line and the regime and the change class on the next, each label, control and message aligned with the others, and under each other on a phone. The release button keeps its own width.

- **A document is never published with its key as its heading.** The publisher refuses a version whose heading would be the document's key: on the drafts store a document the titles catalog has no line for, in a Markdown source a file without `title:` in its front matter. A document an application registers itself, such as a data processing agreement under `dpa`, used to be published headed "dpa", frozen into the version in every language, and nothing said so beforehand. The refusal holds for `legal-consent:publish` and its `--dry-run`, the overview and the editor, and the screens word it in their language. A key the titles catalog names as its own heading is taken as meant.

  **Upgrade:** an application gives every document of its own a title in `lang/vendor/legal-consent/<locale>/titles.php`, or `title:` in the front matter of its Markdown file, before its next release. `legal-consent:doctor` names each one.

- **Save and publish in one go.** The editor's **Save and publish** saves the draft and opens a short dialog of every setting the release takes: the languages it releases and those it leaves out with their reason, the version it becomes, the way it is released and what that means for the people it concerns, the dates and the regime. It offers only the ways the document's type can be released in, and confirming signs the language off as reviewed by the person who confirms and releases. A standard update used to take three screens, and what it would set in motion was shown on none of them.

  **Upgrade:** a host that published the editor views publishes them again for the button and the dialog.

- **A translation that was never published can be added on its own.** Where one language of a text holds a version in force and another was never published, the editor of the missing language offers **Publish the language**: it goes out under the version the others hold, in its mode, and nobody has to accept anything again, because a consent counts across languages. The overview's release would have released every reviewed language as a new version.

  **Upgrade:** a host that published the editor views publishes them again for the button.

- **The editor publishes a text that was never published at once, without an objection window.** It offered only the window, so a first publication was asked for a period, although a first version has nothing anybody could object to. A text with no published version now gets **Publish now**, which releases every ready language in the mode of the document's type, as the overview's release does: a contract asks for its first acceptance, a privacy notice is announced, an informational page goes out silently. The window comes back for the next change.

  **Upgrade:** a host that published the editor views publishes them again for the button.

- **The editor's release with an objection window opens on a window that already holds.** It opened with all three dates on today and said only after the press that the window falls short of the statutory lead time. It now opens announced today, with the objection deadline on the first day the publisher accepts for the document and its regime and the effective date the day after, and it moves both along with the announcement and the regime until somebody sets them by hand. No date field offers an earlier day, the minimum stands under the dates in days with its source, such as § 308 Nr. 5 BGB or § 675g Abs. 1 BGB, the regime is preselected as German standard terms for a contract and every option is named and explained, the change class reads as optional, the two switches say when they are needed, and the preview opens folded. `LegalDocumentPublisher::earliestObjectionDeadline()` and `deemedLeadTime()` give an application's own screen the same numbers.

  **Upgrade:** a host that published the editor views publishes them again for the new form.

- **A re-consent submit with nothing ticked is answered as an error, between the boxes and the button.** `ReConsentForm` used to put its prompt into the status region above the form. It now files the message under `accept`, which the WireKit view shows as a danger alert and the plain view as a `role="alert"` paragraph, both between the documents and the submit button, and it files a short mark under the field of every box still unticked, so each takes its error state and `aria-invalid`. The status region stays empty for it, and the focus stays on the button.

  **Upgrade:** a copy of the re-consent views published before shows nothing for an empty submit, because `status` is no longer set for it. `php artisan vendor:publish --tag=legal-consent-views --force` brings the plain one, `php artisan vendor:publish --tag=legal-consent-wirekit --force` the WireKit one. A test that read `status` after an empty submit reads the error under `accept` instead.

### Fixed

- **A regional locale is headed in its language.** `DocumentTitle::for()` answered a locale such as `de_AT` from the application's fallback language rather than from German, so a version published in it carried an English heading. It reads the language's own line first now, as the acceptance sentence always did.

## [0.53.0] - 2026-11-02

### Added

- **A translator can refuse a text with a reason.** A `LegalTextTranslator` throws `Pushery\LegalConsent\Exceptions\TranslationRefused`, as `truncated()` for an answer cut off at one of its limits or `declined()` for a text it declined, and the editor words it with the next step, inline and from the queue. A queued translation records the refusal for the editor rather than failing its job, so none of them lands in `failed_jobs`. Any other exception still fails the job.

### Changed

- **The re-consent form renders its documents through `consent-checkboxes`.** The title inside the wording links the full text, as at registration, instead of a separate link to read it beside the sentence, and in the WireKit views the text opens in a dialog where `legal-consent.ui.wording_dialog` is on. A host that shows its documents that way can now use the bundled form, objection and termination included. The controls keep the id `legal_{key}` and bind to `accept.{key}` as before. `consent-checkboxes` takes an optional `model` per entry, the key the control binds to under `bind`, and under a binding it keys each entry by its document.

### Fixed

- **The alert-dialogs of the WireKit views render where an application closes every dialog on confirm.** Since WireKit 2.70.0 an alert-dialog refuses `close-on-confirm` without a confirm control, and a dialog that declares nothing takes the application's default. Five of the six dialogs here declared nothing, so under `wirekit.components.alert-dialog.close-on-confirm` set to `true` they threw on the console and fell back with a warning in a request. Each of them closes with its own re-render or form, and now declares `:close-on-confirm="false"`. A published copy of these views keeps its old tags: publish them again, or add the attribute there.

## [0.52.1] - 2026-11-01

### Fixed

- **The views pass `wirekit:csp-audit` from WireKit 2.70.0.** Eleven directive attributes in seven views wrote their argument with `Js::from()` or `@js()`, the encoder for a `<script>` block, which the audit of WireKit 2.70.0 refuses in an attribute: the withdraw, grant, objection and termination buttons, the release of a document's texts, and the dialog of a deferred consent. The WireKit views now encode the value with `AlpinePayload::from()`, which writes it as a literal Alpine's CSP evaluator reads, and the plain views, which render without WireKit, with `json_encode()`. A document key reaches its control as before; only its quoting changes, from `'terms'` to `"terms"`.

  **Upgrade:** an application that published the views publishes them again, with `php artisan vendor:publish --tag=legal-consent-views --force` for the plain ones and `--tag=legal-consent-wirekit --force` for the themed ones.

## [0.52.0] - 2026-10-27

### Added

- **The re-consent form takes the objection to a deemed-consent change, and the free termination where the notice names it.** The deemed-consent notice and the banner both send the subject to the consent page to object, and no bundled view offered the objection there: `reconsent-form` listed only the documents the gate holds, and `consent-settings` renders neither `object()` nor `terminate()`. A window in which that page takes no objection runs out, and `legal-consent:close-objection-windows` then books the agreement. The form now lists every deemed-consent change whose objection window is open for the subject, the set the banner counts down, with the notice's own sentences and a control to object. Where the notice names a free termination, the row offers it too, decided by the rule the notices now share (`FreeTermination`). Each control asks once before it writes, in an alert-dialog in the WireKit view and with `wire:confirm` in the plain one, and each appears only where `allowObjection` or `allowTermination` is on. `ConsentBanner::deemedDocumentsFor()` returns the documents behind `deemedFor()`.

  Once the objection window has closed, the notice still promises the free termination until the change takes effect, so a change whose notice names one stays on the form until then with the termination alone, also after `legal-consent:close-objection-windows` has booked the agreement. `ConsentBanner::terminationOnlyDocumentsFor()` returns those changes.

  **Upgrade:** a copy of the re-consent views published before has no such section. `php artisan vendor:publish --tag=legal-consent-views --force` brings the plain one, `php artisan vendor:publish --tag=legal-consent-wirekit --force` the WireKit one.

- **The JSON API can answer on a host of its own.** `routes.api_domain`, or `LEGAL_CONSENT_API_DOMAIN`, names the host, such as `api.example.test`, and the five routes of the API answer on that host only. Unset or blank, they answer on every host, as before. The withdraw route and the document fragment stay on the application's own host, because a browser reaches them from its pages.

### Fixed

- **The three sweeps stand in the schedule whatever the database held when the scheduler was resolved.** `dispatch-notices`, `close-objection-windows` and `prune` were registered only where their tables existed at the moment a process resolved the scheduler, and a process resolves it once, often while the application boots. A host that booted before `migrate` read a schedule without them for as long as that process lived, in `schedule:list`, a long-running `schedule:work` or a test that reads the schedule. Each entry now carries the check as a filter, which the scheduler reads when the entry is due: a sweep switched on always stands in the schedule, and it still runs only where its tables are there. A sweep switched off in `legal-consent.schedule.*` stays out of it.

## [0.51.0] - 2026-10-26

### Added

- **A document a workspace concludes binds no person.** A registry entry can name the model that concludes it, `'concluded_by' => App\Models\Workspace::class`, for an agreement such as a data processing agreement, which the customer an account stands for signs rather than each person in it. The registration form leaves such a document out, its rules, its checklist and its recorder together, and the gate, the re-consent banner, `statusFor()` and the settings screen leave it out for every subject that is not an instance of the model, also while a new major waits for an active re-consent. It is accepted with `Consent::accept($workspace, 'dpa', $context)` and read with `Consent::hasCurrent($workspace, 'dpa')`, which falls back to false once a new major is published. Recording it for any other subject is refused before a row is written, with `NotAPartyException`, and the JSON API answers `422 not_a_party`. A change notice goes to the workspaces that accepted the version before, through the model's own notification routing, and `legal-consent:doctor` reports a `concluded_by` that names no model or a model without `Notifiable`. A document without the key behaves as before.
- **`legal-consent:draft-from-source` fills the draft store from the Markdown texts.** The admin editor works on the draft store alone and opens empty for a text without a draft, so moving a document from Markdown onto the drafts store left its text behind. The command reads each text of a document on the drafts store from the `markdown` source, or the one `--from` names, in every configured language with the default language first, through the pipeline the editor saves with, and puts the version the source text declares onto the document. A text that has a draft already is kept, a text on version `0.0.0` is skipped, and nothing is published. `--reviewed` marks what was written as reviewed, a translation only when its source text was written in the same run, and `--tenant` names the tenant with tenancy on.

### Changed

- **On MySQL the package's moments are `DATETIME`, so they hold the years after 2038.** Laravel creates a `timestampTz` column as `TIMESTAMP` on MySQL, whose range ends at 2038-01-19 03:14:07 UTC, and from then on MySQL would refuse every row the package writes, a consent included. Migration 000042 changes every time column of the package's tables to `DATETIME`, one statement per table, in the session time zone the rows have been read in, so `accepted_at` keeps the string the hash chain hashed and every link verifies after the change. From then on that string no longer follows the session time zone, and `legal-consent:doctor` names a session time zone on MySQL only while the moments are still `TIMESTAMP`. PostgreSQL and SQLite are unchanged.

  **Upgrade:** `php artisan migrate` runs the new migration, `0001_01_01_000042_hold_the_moments_as_datetime_on_mysql`, which an application that publishes the package's migrations publishes first. On MySQL it copies each of the package's tables once, and writes to a table wait while it is copied, which on a large ledger is worth a quiet moment. A table it cannot lock within three seconds stops the migration, and running it again completes the change.

### Fixed

- **A cell of the plain overview opens and closes its link under one condition.** The link of a cell opened under one `@if` and closed under a second, so the end marker Livewire writes after the first and the start marker it writes before the second stood inside the link. Livewire 4.4 still pairs them, because the start marker is the link's last child, but a condition that leaves an element open is one step away from a block the morph cannot add a node to. The states of a cell are now rendered once and either wrapped in the link or shown as they are, as the WireKit overview already did.

  **Upgrade:** a copy of the plain views published before keeps the split link. `php artisan vendor:publish --tag=legal-consent-views --force` brings the change.

## [0.50.0] - 2026-10-21

### Added

- **`Support\MigrationLocks::bound()` bounds how long a migration waits for a lock.** A migration of this package that alters a table calls it first in `up()` and `down()`: on PostgreSQL the transaction then waits three seconds for its lock and holds it thirty at most, on MySQL the session waits three seconds. An ALTER that cannot take its lock fails instead of stalling every query behind it, and running the migration again is the remedy. A published copy of such a migration calls it from the application's namespace, so it is part of the public API.

- **A regional locale reads the package's catalog of its language.** The catalogs ship per language, and Laravel's translator asks for the given locale and then for `app.fallback_locale`, so an application running `pt-BR` or `pt-PT` showed the banner, the consent and settings screens, the notifications and the validation messages in the fallback language. The package now wraps the translation loader so that a regional locale of the `legal-consent` namespace reads its language, `pt-BR` from `pt` and `de-AT` from `de`, a region nobody listed included. A catalog published for the region under `lang/vendor/legal-consent/` wins over the language key by key. Which version of a legal document a subject sees is decided as before, and every other namespace keeps Laravel's lookup.

## [0.49.0] - 2026-10-20

### Changed

- **On PostgreSQL the retention sweep finds the chains it has to visit in one pass over the ledger.** A run checked every consent row past the cutoff for a newer row of the same subject, one index probe per row, and on a ledger where most subjects consented long ago that is most of the ledger, also on a run that deletes nothing. The first search of a run now groups the ledger once and finds up to 5,000 chains in that pass: over 50,000 such rows it read 14,874 shared buffers in 47 ms, where the search row by row read 254,247 in 263 ms. A run with more chains than that continues row by row from where the pass ended. MySQL and SQLite keep the search row by row, which the alternatives measured there did not beat. Which rows a run deletes is unchanged.

### Fixed

- **The legend of the WireKit overview stays inside a narrow screen.** Each entry kept a state's short and long form on one line, and the longest, 47 characters in German and Dutch, ran past a 320 px screen and scrolled the whole page sideways. An entry still moves to the next line as a whole, and wraps inside itself only where it is wider than the screen.
- **A release on a large ledger no longer waits for its count.** Once a release is written, the admin screens count the people it reaches, and that count reads every consent of the document in the released languages. On MySQL a document with a million consents took seconds, and a count that outlasted the request turned a finished release into an error page. The database now gets `admin.release_count_seconds` for it, 5 by default: PostgreSQL and MySQL stop a longer count, and the status line names the release without the number. `0` skips the count, `null` waits for it, and a custom release screen gets the same answer from `LegalDocumentReleaser::affectsReleaseWithin()`.
- **`legal-consent:doctor` names a session time zone that shifts every recorded moment.** Laravel writes `accepted_at` as the wall time of `app.timezone`, without an offset, and PostgreSQL and MySQL read that wall time in the session's time zone, so a session in another zone stored every consent shifted by the difference. The doctor now compares the two on PostgreSQL and MySQL, with or without tamper evidence, names the shift and exits 1. Its advice for pinning the zone of a chained ledger now names the application's time zone.
- **On Livewire's persistent middleware list, the consent gate stops a component's action.** Livewire re-applies the middleware on that list to a component update over a request for the page, and it stops the action only on a redirect or an exception. The gate answered a component update with a returned `409`, which Livewire dropped, so the action ran for a subject the gate stops everywhere else. The gate now throws that response, and a JSON client still receives the same `409 legal_consent_required`. The quick start shows how to add the gate to the list.
- **`legal-consent:verify-ledger` checks a ledger of any size in the same memory.** The command kept the newest row of every chain and every pair of subject and token until the end of the run, so the memory it needed grew with the number of subjects, and a large ledger stopped the process before it reported anything. It now looks the newest rows up a batch at a time and counts the pairs in the database.
- **Two overlapping runs of `legal-consent:close-objection-windows` no longer deem a subject twice.** A run that outlasted its lock and the next hourly run beside it could both read a subject's latest action before either wrote, and each appended a `DeemedAccepted` row. Each subject is now decided under the row lock every append takes, so the second run reads the first one's row and passes the subject over.

## [0.48.0] - 2026-10-19

### Added

- **Placeholders are filled and checked, and an application's own text renders without being published.** `Content\Placeholders` fills `{{ name }}` placeholders from the values it is given and refuses a name it was not given or one without a value, naming every such placeholder in `UnresolvedPlaceholders`. A value is escaped for the text's format, so it never becomes markup. `RenderPipeline::render()` renders, sanitizes and hashes a text as a published document is, with its placeholders filled first, and asks for no document key, no version and no acceptance sentence, for a text an application publishes on its own terms, such as the terms of each shop on a storefront.

### Changed

- **The WireKit views need WireKit 2.68.0 or newer.** 2.68.0 is the oldest release this package's test suite installs, so `ui.variant = auto` serves the WireKit views from it and the plain views below it.

### Documentation

- **Legal texts per shop, kept in a tenant's own database, are documented.** The tenant the resolver answers can be a shop, which gives each shop its own active version of every document and its own consents. With `database.connection` left at `null` they are kept in the database a tenancy package switches to, and a source fills each shop's values with `Placeholders`.

### Fixed

- **A superseded acceptance is kept for the retention period after it was superseded, not after it was given.** `legal-consent:prune` measured the period of a superseded record from its own acceptance, while `retention_after_end` is how long proof is kept after a record's relevance ends. An acceptance that had held for longer than the period was deleted on the first run after it was replaced, and a period of its own in `retention_by_document` ended years too early: terms accepted in 2026 and superseded in 2034, with self-billed invoices under them until the end of 2033, lost their proof in 2036 under ten years. The period of a superseded record now runs from the acceptance of the record that superseded it, for the consent ledger and the delivery proofs alike. An orphaned record keeps its own acceptance as the start.

## [0.47.0] - 2026-10-18

### Added

- **A source can count its own versions.** A custom source may return `sourceVersion` on its `RawDocument`, such as the whole number another system gives each revision of a text. It is recorded word for word beside the SemVer version, on the published version (`source_version`) and on every consent given to it (`document_source_version`, also in `history()`), and it decides nothing. A source that gives a source version and no SemVer version publishes each new one as the next minor of the active version, the first as 1.0.0, and refuses a changed text under a source version it published already.

  **Upgrade:** run `php artisan migrate`, or publish the new migration `0001_01_01_000041_record_the_version_its_source_counts` first where the migrations are published. A consent folds its source version into its record hash only when it has one, so every row written before keeps its hash and no chain needs re-chaining.

### Changed

- **The WireKit views are served from `pushery/wirekit` 2.67.0.** Below it `auto` serves the plain views, as it did below 2.56.0 until now, and `legal-consent:doctor` names the floor. 2.67.0 is the oldest release the package's own test suite installs, and so the oldest one the WireKit views are proven against.
- **`composer.json` suggests `pushery/sqlens-for-laravel`.** Seven migrations carry its `#[NoSqlOnDriver]` attributes, which tell sqlens why a migration runs no SQL on an engine. Without sqlens the attributes are never read.

### Documentation

- **The heartbeat documentation names seven failure-only names to alert on, not six.** Since 0.45.0 a run whose notice a listener held back sends its own heartbeat, `legal-consent:dispatch-notices.canceled`, which makes seven names that are sent only when a run failed. The retention page and the Boost skill both listed it, while the sentence under each list still said to alert on six. Both now say seven.
- **The Boost skill names the four commands it left out.** `legal-consent:rerender`, `legal-consent:changes`, `legal-consent:cache-flush` and `legal-consent:verify-ledger` were missing from the skill that Laravel Boost loads into an application, so its agent never suggested them. Each now has a line, with a sentence on when it applies and how it treats tenants.

### Fixed

- **The migrations the package publishes call no internal class any more.** `Pushery\LegalConsent\Support\TableLookup`, which those migrations call, is part of the public API now. Once published, a migration runs in the application's own namespace, and an application that analyzes its migrations with PHPStan reported every one of those calls as a call into an internal class, which it could not fix without editing a published file.
- **The legal-text dialog offers its page as a button, and its text fills the dialog.** “Open as a page” stood in the footer as an underlined link beside the Close button. It is a button now and still opens the page in a new tab. The text kept the readable measure of a page and ended well short of the dialog, beside an empty strip. The dialog now asks for it without that measure, because the dialog itself already caps the line length.

  **Upgrade:** a copy of the WireKit views published before keeps the link and the narrower text. `php artisan vendor:publish --tag=legal-consent-wirekit --force` brings both changes.

## [0.46.0] - 2026-10-15

### Added

- **A document can keep its records for longer than `retention_after_end`.** `retention_by_document` gives a document a retention period of its own, such as `'partner_terms' => '10 years'` for an agreement that self-billed invoices rest on, and `legal-consent:prune` keeps that document's superseded and orphaned consent records and its delivery proofs until the period ends. Every other document keeps the default. A value that is not a period stops the sweep before it deletes anything, and `legal-consent:doctor` names the document.
- **`legal-consent:verify-documents` names a document on the draft store that was never released.** Such a document has no active version, so the placeholder check never saw it, while its page shows the file it ships with under `resources/legal` until the first release. The command now reports it with its key and locale, as a warning, and with `--placeholders-fail` as a failure. A document whose source is a file is never reported: the file is its text.

### Fixed

- **On PostgreSQL with a schema per tenant, the package finds its own tables.** With `search_path` set to `tenant, public` and the tables in `public`, Laravel's schema builder looks only in `current_schema()`, the tenant schema, while every query walks the whole path. So the sweeps reported the database unmigrated and swept nothing, the ledger wrote its records without their macs and its root boundary went unstamped, `legal-consent:check-drift` and the other commands that run in every tenant skipped a tenant holding only drafts, and a migration could add a column or a marker table the database already had. Every table, column and index lookup now asks where a query finds the table.
- **A change notice in a language Carbon has no date format for writes its dates as ISO dates with every Carbon release.** Since 0.44.0 such a notice was meant to fall back to the ISO date, and it did so only with `nesbot/carbon` 3.14.2 or later. The releases before it, which Laravel 13 installs from 3.8.4 on, format a date in such a language as the letter `L`, so the built-in German wording read "Bitte stimme bis zum L zu" where the deadline belongs, and the effective date, in the notice and in a subject that carries it, read the same way. The notice now asks Carbon for the language's long date format and writes the ISO date when there is none.
- **A ticked checkbox that a mandatory document shares with published documents records them while that document has no published version.** With `registration_field` naming one control for a privacy notice and the pages beside it, a registration whose box was ticked threw `UnrecordableConsentException` for the privacy notice as long as it was unpublished, and recorded nothing at all, not even the pages. The validation rules ask nothing for a document with no published version, so the tick answers for the documents behind the box that are published: the registration now records them, leaves the unpublished document open and logs a warning naming it. A box of its own that comes back ticked for such a document still throws, and so does a shared box with nothing published behind it.

### Security

- **`league/commonmark` is required from 2.10.2.** Two denial-of-service advisories reach the Markdown pipeline every legal document renders through: crafted code fences, reference links and emphasis delimiters slow down the core parser (PKSA-9q1p-3s19-bp1q, fixed in 2.9.1), and a crafted table makes the table extension's block-start scan take quadratic time (PKSA-m4t9-vsgq-8khn, fixed in 2.10.2). The previous constraint, `^2.9`, still admitted releases with both open. An application on 2.10.2 or later needs no change; see the upgrade guide for one that holds an older release.

## [0.45.0] - 2026-10-05

### Added

- **`LEGAL_CONSENT_DOUBLE_OPT_IN_CONFIRM_WITHIN` and `LEGAL_CONSENT_RETENTION_AFTER_END` set the confirmation window and the retention from the environment.** Both could only be changed in a published configuration file, which keeps every other default of that file at the value it had when it was published. The values are checked where they are read, as before: a window that names no positive period makes `Consent::confirm()` refuse, a retention that does not put the cutoff at least a day in the past makes `legal-consent:prune` delete nothing, and `legal-consent:doctor` reports either. An empty value counts as unset.
- **`legal-consent:doctor` names a session time zone no connection key pins while tamper evidence is on.** The chain hashes `accepted_at` as the database renders it, which on PostgreSQL and MySQL follows the session time zone. Laravel sets that zone only from a `timezone` key on the connection, and its own `pgsql` and `mysql` connections carry none, so the server decided, and a change on its side made `legal-consent:verify-ledger` report every chained row as broken. The documentation said only that the key must not change; it now says to set it, and why.
- **`Consent::owed()` answers the question `EnsureLegalConsent` asks, from one read of the ledger.** With `gate.first_use` on, the middleware asked `outstanding()` and then `firstAcceptance()`, and each read the subject's ledger on every request it guards, a ledger that grows with the age of the account. `owed($subject, $locale, firstAcceptance: true)` returns both sets from one read, each document once, and the middleware asks it. A class that implements `ConsentManager` itself gains the method; see the upgrade guide.
- **`PublishedVersion::$tenantId` names the tenant of the version `Consent::publishedVersion()` returns.** `PublishedDocument` carried it already; the version, read from the set the consent gate caches, did not, so a multi-tenant application could not confirm whose acceptance sentence it held. The cached rows carry the tenant now, under the cache key `legal:enforceable:v3`: entries an earlier release wrote are not read and expire on their own. The documents `Consent::outstanding()` returns carry `tenant_id` as well, and the contract lists it among the attributes it guarantees.

### Changed

- **The document fragment answers with `X-Robots-Tag: noindex`.** With `routes.fragment` on, its address stands in the markup of every registration form that opens a document in a dialog, and it answers the published text without the host's page around it, a thin copy of the page the checkbox links to. The header keeps it out of search indexes; the dialog reads it as before.
- **`composer.json` names the publisher, links the documentation and says what the package is for.** Packagist and `composer show` read all three from the manifest, which carried only the keyword `laravel`: `authors` now names Pushery, `support.docs` points at the documentation portal the README links, and the keywords add `consent`, `gdpr`, `dsgvo`, `legal`, `terms`, `privacy` and `audit-trail`.
- **Comments in the shipped source describe the code beside them.** Several cited a query clause, a number or a framework behavior the code does not have. The ledger snapshot of `legal-consent:close-objection-windows`, for example, was explained with a set that only a re-consent builds and with a paging method the sweep does not use; the comments now give the reason the snapshot is taken. In the published checkbox stubs, the note on the opening PHP block now names the rule that matters when editing them: Blade pairs each `@php`, one-line or block, with the next `@endphp`, so no block may follow a one-line `@php(…)`. A stub published earlier still carries the old note, which blamed leading parentheses instead. The note on the JSON API's rate limit said it runs first; Laravel's middleware priority runs the guard before it, so the limit counts authenticated writers and does not slow down attempts to guess a token. The plain legal-text overview explained its focus handling with a confirmation dialog it does not have: its release takes effect on one click, and only the WireKit overview asks first. The page on managing legal texts says so as well. The WireKit consent banner said its countdown keeps a one-second timer whatever `show-seconds` says; without seconds the kit ticks every 30 seconds, and from WireKit 2.56.0 it stops while the tab is hidden.
- **The published configuration says what `cache.enforceable_ttl` bounds.** Its comment, the class it configures and the configuration reference said the TTL delays a scheduled `enforce_from`. The gate compares the time windows with the clock on every read, so a boundary takes effect on time; the TTL bounds how long an `is_active` change made outside a publish stays unseen, which is what all three say now.
- **The published configuration describes the delivery proof and the tamper chain as they work.** The `durable_medium` comment said the notice sweep writes a proof row for each subject. The row is written when the mail channel has sent a notice, so a queued or refused notice has none, and `channels` only names the medium the row records: the notice goes out on `notifications.channels`. The `tamper_evidence` comment said a retention prune shows as an expected break in the chain. The prune re-links the chains it shortens and leaves a chain that fails to verify untouched, so a break `legal-consent:verify-ledger` reports after a prune was not made by it. A config published earlier keeps the old comments. The configuration reference, the `SendsNoticeMail` contract, the `NoticeDispatched` event and the two ledger models now say the same.

### Documentation

- **The JSON API's documentation says where `expected_content_hash` comes from.** The API compares the value and hands it out nowhere: `GET /legal/status` carries no text and no hash, and the fragment serves the body. The page now shows a client taking the sentence and its fingerprint from the backend through `publishedVersion()`, captured when the sentence is rendered, and says that a bare `content_hash` guards the body alone.
- **The note on the retention index says what a run costs once rows pass the cutoff.** The note on migration 000027 and the 0.24.0 notes measured a ledger with no row older than the cutoff, where a run that deletes nothing reads a few pages. A subject's current row is never removed, and once it is older than the cutoff every run checks it for a newer row of the same subject, document and locale, so the cost of a run grows with the rows past the cutoff: on PostgreSQL 18, 50 000 such rows cost 250 512 shared buffers and 278 ms. The note says so now.
- **The upgrade guide marks its warnings with bold text alone.** Eight notes opened with a warning sign that the bold sentence beside it already carried. The comments in the shipped source dropped the same sign in 0.35.0.
- **The installation guide names the end of MySQL's `TIMESTAMP` range.** Laravel creates the package's time columns as `TIMESTAMP` on MySQL, which holds instants up to 2038-01-19 03:14:07 UTC. A release date past it is refused there while PostgreSQL and SQLite store it, and from that day on MySQL refuses every row the package writes. The guide says so, and what lifts the limit.
- **The README and the upgrade guide state what holds rather than a count or a process.** The upgrade guide gave a count of helper call sites that nobody could reproduce; it now gives the floor that stays true as the code grows. The README's quality bar described when the maintainers run their checks; it now says what every change is held to before it is released.
- **The package no longer promises how a court will weigh its records.** The README, the Packagist description and the documentation's front page opened with that promise, a verdict only a court gives, while the package reads an intact chain as no evidence of re-chaining rather than as proof of authenticity. They say what it records instead: the exact text each person accepted, in an append-only ledger.
- **The retention guide says how to hear about a sweep the scheduler skipped.** A run that dies holding its overlap lock keeps the next one from starting, and the comment beside the prune schedule said Laravel does not report that, so the only sign would be a missing heartbeat. Laravel logs nothing, but it dispatches `ScheduledTaskSkipped`; the comment says so now, and the guide shows a listener that reports a skipped `legal-consent:` sweep at once.
- **The documentation states the WireKit floor the package applies, and the keys WireKit's screen-reader strings use.** Three pages still named 2.26.0 as the version from which the WireKit views are served; the package serves them from 2.56.0. The section on screen-reader strings gave a check command and an override keyed by the bare English text, while WireKit's components ask for keys prefixed `wirekit::`, so the check reported every locale as untranslated and the override applies only through WireKit's legacy key bridge. The installation page now also lists `legal-consent-assets` among the publish tags and says what `legal-consent-wirekit` replaces, and when.
- **The upgrade guide, the contributing guide, the bug report form and the security policy say what holds for a reader of the released package.** The 0.25.3 upgrade notes said that release's new extension declarations could stop an install; `laravel/framework` already required the same four extensions, so nothing changed for an install. The contributing guide asked for tests in a repository that ships without its suite, and the security policy answers in words rather than emoji shortcodes, which an installed copy shows as their raw names.

### Removed

- **The translation keys `ui.admin_release`, `ui.admin_edit` and `ui.admin_edit_for`, which no view of the package reads.** The views stopped reading `ui.admin_release` in 0.36.0 and the other two in 0.19.0, so an override of them in `lang/vendor/legal-consent` changed nothing on a screen. A copy of the legal-text overview published before those releases still reads them and shows the key itself on this release; publish the views again, as the upgrade guide describes.

### Fixed

- **A WireKit installed from a branch named like a version counts as new enough for the themed views.** Composer reports a checkout of a branch such as `2.x` as `2.x-dev` and orders it above every release of its line. The floor check compared that string as written, so `2.x-dev` fell below 2.56.0 and the default `auto` variant served the plain views; it now reads the `x` as Composer does, and `2.55.x-dev` still counts as below.
- **The WireKit overview of legal texts shows each language's state when no editor route is configured.** The cell's link was opened inside one `@if` and closed inside another, and Blade pairs a component's tags when it compiles the view, so the badges of a cell rendered only when the cell had an editor URL. With `legal-consent.admin.editor_route` on its default, `null`, every cell of the WireKit matrix was empty: no draft, no review state, no machine marker, no pending update. The badges are now rendered once and wrapped in the link only where there is one. The plain view was not affected. A WireKit copy of the view published from 0.36.0 on keeps the empty cells until it is published again.
- **Activating a version and re-reading a frozen change description go through the model class configured in `legal-consent.models`.** `LegalDocument` switched off the other versions of a document, and `LegalChangeSet` and `LegalChangeItem` re-read a partially loaded row before a write, through their own class, so the global scopes, connection and table of a host's subclass did not apply on those three paths.
- **Eager-loading `legalConsents` works for more than 65 535 subjects at once on PostgreSQL and MySQL.** The relation binds every subject key as a string, and one prepared statement takes at most 65 535 bound parameters on both engines, so `User::with('legalConsents')` over more subjects than that failed with `number of parameters must be between 0 and 65535` or with error 1390. The keys now go to the database 10 000 per statement, and each subject's consents still arrive newest first.
- **On MySQL, the gate's reads for one tenant no longer scan every tenant's documents.** With tenancy on, the gate's cache reads the active versions of one locale for one tenant, and a flush asks which locales a tenant has published in. No index on `legal_documents` led with `tenant_id`, so MySQL read the whole table for both: with 10 000 tenants of 36 rows each, 360 000 rows and about 106 ms for one read on MySQL 8.4. Migration 000040 adds an index on `tenant_id`, `locale`, `is_active` and `key`, and the same read becomes a lookup of the six rows it returns. PostgreSQL 18 answered both reads with a skip scan already. Run the new migration.
- **The legal-text editor's poll during a queued translation no longer renders the page on every tick.** Every three seconds, for as long as the translation ran and up to the hour its marker lives when no worker takes the job, each tick read the drafts of every language with their text and sent the text back in the response, although a tick can take nothing while the run is going. The views now poll `pollTranslation`, which answers without a render until the run has ended. The editor also reads the marker before the draft now: a translation that finished between the two reads was reported as failed, and the page stopped waiting for a text that had been written. A view published before this release keeps the full render on each tick until it is published again.
- **`legal-consent:verify-ledger` reaches its report however many rows are broken.** It kept every break as a line of text in order to print the first twenty, so a ledger in which every chained row breaks, which a wrong, rotated or missing `tamper_evidence_key` causes, needed memory in proportion to its size, and a large one ran out before the hint that names that cause. The command now counts every break and keeps the text of the twenty it lists, and it reads the unchained rows inserted after chaining began a page at a time. The report reads as before.
- **`legal-consent:verify-documents` reads the published versions a page at a time.** It read every active version of every tenant, rendered text included, at once and held them until the report was printed, so its memory grew with the tenants, documents and locales of the installation, and a large one could end the audit in a memory error instead of a report. It now reads 50 versions at a time, by id, and its notice-mode check keeps only the key, major, locale and mode of each version. The findings come in the order the versions were written rather than by key and locale.
- **A version the publisher reactivates reaches the gate at once.** The document model dropped the gate's cached set when a row was saved, inside the write's transaction, so a request between the save and the commit could cache the old set again. A reactivated version sends no publish event, so nothing dropped that set afterwards and the gate kept it until the cache expired. The model drops it after the commit now.
- **`hasAcceptedCurrentLegalMany()` reads the ledger once, for the keys it is asked about.** It went through `statusFor()`, which folds every row of the subject's ledger, a read that grows with the age of the account, while its docblock recommended it over the single-key method for a cost that method no longer had. It asks the manager's new `hasCurrentMany()`, which reads the ledger once for the asked keys that have a published document; the answers are the ones it gave before. Under `Consent::fake()` it now answers what `hasAcceptedCurrentLegal()` answers for each key.
- **The consent banner reads the subject's ledger only for the keys its open windows concern.** While a re-consent or objection window was open, `ConsentBanner::forSubject()` folded every row of the subject's ledger on each authenticated render, a read that grows with the age of the account. It asks about the keys of the open windows now, as the gate does, and shares that one read between the two banners. `pendingFor()` and `deemedFor()` called on their own read their own keys, and no longer write the holdings back into `$accepted`.
- **A queued translation that outlasts the worker's timeout fails there, on its first attempt.** The worker reaches the job's `failed()` at a timeout only when the job fails on its timeout or has no tries left, and `TranslateLegalDraft` set neither. Under a worker started with `--tries=3` the editor kept saying a translation was running through every attempt, each one calling the translator again. The job sets `$failOnTimeout`, so the editor says at once that the translation did not finish, and its docblock no longer counts `queue:restart` among the cases that end a running job.
- **The legal-text editor words a refused text in the language of the screen.** A missing translator, a text over the size limit and a text the HTML parser stopped in reached the status line as the exception's English message, which named a class to bind or quoted the parser, on an admin screen in any language. The editor now words the three from `DraftRefusal` in all seven languages, and a queued translation records the refusal rather than the message, so the editor that reads the record words it in its own language. `LegalDocumentTooLarge` carries the size and the limit as `bytes` and `maxBytes`.
- **A change description is checked against the columns it is written to.** A `subject`, `partyName`, `partyLocation` or `partyContact` over 255 characters was stored by SQLite and refused by PostgreSQL and MySQL at the save, with a driver error naming a column, and a `headline`, `impact`, `detail` or `purpose` over 65,535 bytes was refused the same way by MySQL. The `ChangeItems` builder now refuses such a value when it is described, with `InvalidChangeDescription` naming the argument. The four short values are measured against the default string length the application sets, the width their columns were created with.
- **`statusFor()` gives `accepted_at` as ISO 8601 with its offset, as `history()` does and the documentation shows.** It read the column off a query row as the driver renders it: `2026-09-27 01:06:11` on SQLite and MySQL, in the application's timezone and without saying which, and with the session's offset on PostgreSQL. The `at` values of the gate's standing, which `statusFor()` reads, are normalized the same way.
- **An empty `legal-consent.locales` means the same thing everywhere: the default locale alone.** The publisher read an empty list as any locale, the admin screens and the document route as none, so the editor refused to open and the route answered 404 for every language, and the commands as the default locale. A release of the overview then reported "across 0 locale(s)" after stamping the draft with a version and writing nothing. Every reader now takes the list from `DocumentMatrix::locales()`, and a release that names no locale is refused before it stamps anything.
- **A draft is changed through the model class configured in `legal-consent.models`.** The draft writer created a draft through that class and changed it through the query builder, so an observer on a host's subclass heard the creation of a draft and none of its later saves, reviews, translations or version changes. Every change now goes through the model as one atomic statement that fires `updating` and `updated`. The config says which writes stay outside the model on purpose: erasing a subject and the retention sweep.
- **The optional v1 backfill imports all or nothing on every engine.** Laravel runs a migration in a transaction only where the schema grammar supports one, which PostgreSQL does and MySQL and SQLite do not. A backfill that failed after its first chunk kept that chunk, and the next run found a backfilled row and skipped the rest as already done. The import now runs in one transaction, so a run that fails leaves no row behind and can simply be run again.
- **A sweep started by hand with `--isolated` no longer runs beside the scheduled one.** The scheduler's overlap lock is named after the schedule entry and `--isolated` takes a lock named after the command, and the scheduled sweeps did not pass `--isolated`, so each lock guarded only its own path. The three sweeps are now scheduled with `--isolated`, and the isolation lock expires with the scheduler's overlap lock, 55 minutes for the hourly sweeps and 120 for the prune, instead of after an hour.
- **`legal-consent:doctor` reads a document without a `legal_basis` as the contract it is published as.** Two of its checks compared the missing basis strictly and skipped the entry: a `locale_fallback` set on it, which has no effect on a contract, went unreported, and the question about the routes where a subject exports or deletes their data was not asked although such a document gates. Every reader of the registry now takes the basis from one place, `DocumentMatrix::legalBasis()`, which answers `contract` where none is set.
- **`legal-consent:dispatch-notices` names a listener's hold-back as what it is.** A version a `NoticeDispatching` listener canceled was counted with the versions the recipient limit held back, so the run ended on "held back by notifications.max_recipients_per_run" and sent the `legal-consent:dispatch-notices.held` beat, with remedies that cannot release it. It now has its own closing line and its own beat, `legal-consent:dispatch-notices.canceled`, and the run still exits 1 because the notice is still owed. A dry run says that it does not ask the listeners.
- **`legal-consent:check-drift` fails over a published version whose source cannot be read.** A missing source text was passed over even with a version in front of readers, so a deployment that left its legal texts behind read "No legal-document drift detected." over nothing compared. The check now reports such a version and fails, says how many published versions it compared when nothing drifted, and `legal-consent:rerender` refuses the same version instead of calling it current. A source written by people (`AwaitsAuthoring`) whose text is unwritten or in review is still passed over.
- **`legal-consent:doctor` reports a database it cannot reach whatever the configuration.** Its readers treat a failed query as a schema that is not migrated yet, and only the tamper-evidence check and the `database` notification channel let a refused connection through. With tamper evidence off and only the `mail` channel, an unreachable database read as an installation with nothing to report. The doctor now opens the connection before any reader runs and says when it could not.
- **A change class longer than 48 characters is refused with a reason, not a database error.** The class is frozen into a 48-character column. A longer one was kept by SQLite and refused by PostgreSQL and MySQL at the write, so a deemed-consent release from the legal-text editor ended in a server error instead of a status message, and `legal-consent:publish --change-class` in a database error. The publisher now refuses it before it writes, in the publish and in its dry run, and the editor words the refusal in its own language. The editor's field takes at most 48 characters.
- **A draft change description loaded with a partial select can be deleted.** The delete guards of `LegalChangeSet` and `LegalChangeItem` read the state off the model, which a `select(['id'])` does not load, so deleting such a row ended in an `Error` instead of deleting a draft or refusing a published row. A published row whose state was set to draft in memory passed the guard and met the database trigger's raw error. Both guards now read the stored row, as the update guards do, and refuse with `LegalDocumentFrozenException`.
- **A consent context is checked against the columns it is written to.** Only the subject's key was checked before a write. A `source` over 32 characters, a request id over 64, a user agent over 65,535 bytes or an IP address that is none was stored by SQLite and refused by PostgreSQL or MySQL with a driver error naming a column, in the middle of a registration. `ConsentContext` now refuses such a value when it is built, with `InvalidConsentContext` naming the property, and `fromRequest()` records an address the server supplies but cannot be read, such as a socket path, as none.
- **A Markdown source saved with a byte order mark keeps its frontmatter.** An editor's "UTF-8 with BOM" writes the mark in front of the opening `---`, so the Markdown driver read the whole file as body: the document took its key as its title and had no version, no `material` flag and no acceptance sentence, and the frontmatter appeared in the legal text. The driver now drops a leading byte order mark before it reads the frontmatter.
- **A voluntary consent's checkbox may submit `on`.** The registration rule for a voluntary consent was `nullable|boolean`, which refuses the `on` a checkbox without a `value` attribute submits, while a mandatory document's `accepted` rule and the recorder both read it as ticked. A registration form that renders its own checkboxes failed validation as soon as a visitor ticked a voluntary consent. The rule is now `CheckboxAnswer`, which takes every value `accepted` or `declined` takes and refuses anything else, with a message in every bundled locale.
- **A confirmation window that names no period is reported as a configuration error.** `double_opt_in.confirm_within` was read for the first time when a subject confirmed. A value such as `7 Tage` failed every confirmation with the date library's own exception, and one such as `7 days ago` turned every confirmation away as too late, which reads like the subject's mistake. `Consent::confirm()` now throws `InvalidConfirmationWindow` with the key's name for both, `legal-consent:doctor` reports the value, and an ISO 8601 duration such as `P7D` is documented beside the relative times.
- **A dry run of `legal-consent:publish` names a new version that keeps the text.** The dry runs, for one document, for `--all` and for `--locales`, called a version unchanged when its text matched the active one, while the real run looks a version up by its number. A source that raised only the number was reported as already active, and the run then wrote a new version, under a mode that gates asking everybody again. A dry run now reports a version as unchanged only when its number and its text both match.
- **A publish checks the version it replaces under the lock it writes under.** `legal-consent:publish` and the other single-language publishes read the active version for their checks before they took the activation lock. Two writers of one document could both pass the checks against the same version, and the later one deactivated the higher version the earlier had just activated, a re-consent version among them. The checks now run under the lock, inside the transaction that writes the version, as a multi-language release already did.
- **`LegalDocumentPublished` is dispatched after the publishing transaction commits.** It was dispatched inside the release transaction, once per language, so a listener that sends a notice could act on a version that a failing later language then rolled back, and a queued listener could reach a worker before the row was committed. The event now implements `ShouldDispatchAfterCommit`: a release that rolls back dispatches nothing, and a listener runs once the release is final.
- **With tenancy on, a cache flush reaches the tenant it is for.** Both caches key their entries by tenant, and they were flushed under the ambient one. `legal-consent:cache-flush` runs in the shared bucket, so it flushed that bucket alone and reported success while every tenant's cache stood. A write to a document from a console command, a scheduled sweep or across tenants flushed the gate's set of the shared bucket, and the document's tenant kept the old set until the TTL ran out. The command now flushes every tenant that has published documents or drafts, plus the shared bucket, or the one `--tenant=` names. A write flushes the set of the document's own tenant.
- **`legal-consent:verify-documents` and `legal-consent:renotify` tell tenants apart.** `verify-documents` reads every tenant's documents at once and compared the notice modes of a key and major across all of them, so two tenants that published the same major in different modes failed the audit as one document whose locales disagree. It compares within each tenant now, and a finding names the tenant of the row. `renotify` without `--tenant` took whichever tenant's version came first, so repairing one tenant could re-open another's notices. Where a version exists in more than one tenant, it now lists them and changes nothing until `--tenant=` names one.
- **Two installations under different table prefixes can share one database.** The migrations name twelve indexes themselves, because the name Laravel would generate can pass the 64 characters MySQL allows, and Laravel uses such a name exactly as given. On SQLite and PostgreSQL an index lives in the namespace of the database or the schema, so the first installation took those names and the second stopped on the first of them. The names now carry the table prefix, as the triggers and trigger functions already did. An installation that migrated under a prefix keeps the names it has, and a rollback drops an index under whichever name it carries. Without a prefix nothing changes.
- **A table prefix with a capital letter no longer stops the migrations on PostgreSQL.** The schema builder quotes the names it creates, so a table under such a prefix keeps its capital. The package's hand-written statements, the index that holds one active version and the guard triggers among them, named it unquoted, and PostgreSQL folds an unquoted name to lower case: the first migration failed with `relation … does not exist`. They quote it now. A lower-case prefix, and an installation without one, see no change.
- **On PostgreSQL, a `TRUNCATE` no longer removes what the delete guards protect.** A trigger refuses a `DELETE` of a `legal_documents` version a consent points at, and of a published change description. A `TRUNCATE` fires no row trigger, so it removed both, and Laravel's `truncate()` issues one on PostgreSQL. Migration 000039 adds a statement trigger to each of the three tables that refuses the `TRUNCATE` while the table holds such a row. On SQLite, `truncate()` is a `DELETE` and was refused already. MySQL runs no trigger on `TRUNCATE TABLE`, so there the statement is held back only by the privileges of the database user.
- **Saving a change description replaces the draft whole or not at all.** `ChangeItems::for(…)->save()` rewrote the headline, removed the draft's entries and then wrote the new ones one at a time. When the database refused an entry, a `subject` longer than its 255 characters on PostgreSQL or MySQL for example, the save threw and left the new headline beside the entries written before the refused one, with the earlier entries gone. The release check reads only the headline and the impact, so the next release would have frozen that partial description into its notices. The save now runs as one transaction and leaves the earlier description as it was, and `ChangeItems::discard()` removes a draft's entries and its header together in the same way.
- **A notice sweep that an error stops no longer holds back the notices it had not handed over.** `legal-consent:dispatch-notices` records a chunk's notices as on their way before it hands them over. An error that is not a failed notice ends the run, a queue that cannot be reached for example, and it left that record on every subject from there on, although nothing was sent: the next runs passed them over for `notifications.requeue_after_minutes`, then counted an attempt that never happened, and after `notifications.max_attempts` such stops reported them as unreachable. The run now puts their records back as they were, and the next run serves them. A subject whose notice went out or failed before the stop keeps its record.
- **`legal-consent:doctor` counts the cache-table reads of a database-backed document cache correctly.** Its note said that the four asks of a documented request cost four SELECTs against the cache table. The per-request memo answers three of them, so a request pays one SELECT for each locale it reads. The advice to point `LEGAL_CONSENT_CACHE_STORE` at a store that is not the database stands.
- **Only the control whose action is running reports itself busy.** The withdraw and grant buttons of the settings screen and the release button of the legal-text overview named their action without its argument as the loading target, so while one entry was being withdrawn every withdraw button in the list carried `aria-busy`, and a screen reader heard each row as busy. Each target now names the call of its own control. A view published before this release keeps the old target until it is published again.
- **`SubjectToken::forSubjects()` reads both ledgers through the models mapped in `legal-consent.models`.** It queried the package's own consent and notice classes directly, so a model of your own, with its scopes, never saw that lookup. Every other path already went through the mapping.
- **An update attempted on a notice's delivery proof names `legal_notices`.** The `LedgerImmutableException` it raises said `legal_consents is append-only` and advised appending a ledger entry, a way that does not exist for a delivery proof. It now names the notices table and says that a notice sent again is proved by a row of its own. The message for a recorded consent is unchanged.
- **On a synchronous queue, `legal-consent:dispatch-notices` carries on past a mail the transport refuses.** There the queued notices run inside the sweep, and Laravel reports a refused mail as `NotificationFailed` and throws it on. The run ended at the first refused address: the subjects after it were recorded as on their way and skipped until `notifications.requeue_after_minutes` ran out, the version was not stamped, and a refused subject's in-app notice was never created. The refusal now ends only that subject's notice on that channel, as it does on a worker. The subject's other channels are still sent, the failure counts against that subject alone, and the sweep goes on. Any exception that Laravel did not report as a failed notice still ends the run.
- **sqlens reads migrations 000033 and 000036 as deliberately empty where they are.** Both return without SQL on PostgreSQL and SQLite, and 000036 has nothing to undo on any driver, because its index belongs to migration 000025. 0.44.0 gave sqlens's `#[NoSqlOnDriver]` attribute to the migrations that do nothing on a driver by design and missed these two, so `sqlens:lint` still reported them. If you lint copies you published, publish them again: `php artisan vendor:publish --tag=legal-consent-migrations --force`.

## [0.44.0] - 2026-10-04

### Added

- **`legal-consent:publish --locales=de,en` publishes the languages of a document together.** One transaction, one notice mode, all or none. A change of mode between two versions, `--editorial` to `--info` for example, is refused one language at a time, because every language of a version carries the same mode; for a Markdown source there was no command that could make it. The refusal now names this command, and `--dry-run` previews the joint publish with the same guards.

- **Publishing names a changed acceptance sentence.** The sentence is frozen into a version and copied into every consent given under it, and moving a document from Markdown to the drafts store changed it without a word, because the drafts store takes it from the translation files rather than from the front matter. `legal-consent:publish`, its `--all` and `--locales` forms and every `--dry-run` now print the old and the new sentence whenever a version changes it, and a release from the admin screens names the languages whose sentence changed in its status line. The guide to managing legal texts says how to keep your own sentence when you move a document.

- **`legal-consent:verify-documents` reports a legal text that went live as a placeholder.** An active version on `0.0.0`, or one whose text, title or acceptance sentence carries a placeholder marker, is named with its key, locale and version. The markers come from the new `placeholder_markers` key, `['LEGAL-PLACEHOLDER']` by default. A placeholder is a warning; with `--placeholders-fail` it fails the run, so a release check can keep a placeholder from reaching a launch even when the text was written in the editor and never existed as a file.

- **`LegalHtmlSanitizer::allowedElements()` and `LegalHtmlSanitizer::allowedAttributes()` return what a sanitized text keeps.** An application that tests its rich-text editor against the sanitizer can read the list from the package instead of copying it, and the test follows the package when the list grows. The two readers return the lists the sanitizer enforces; its behavior does not change.

- **`Consent::publishedVersion($key, $locale)` reads a published version without its text.** A form that shows the acceptance sentence on every page needs the sentence, the hash, the version and the type, and `published()` read the whole row, text included, from the database on every call. The new read answers from the cached set of active documents the consent gate already reads, so it costs no query after the first, follows the same language fallback as the text, and is refreshed by every write to the documents table through the package. It returns a `PublishedVersion` with `uiWording` and `acceptanceFingerprint()`. `Consent::fake()` answers it from what the fake publishes.

### Changed

- **Comments in the shipped source give the reason in terms of the code.** Comments that described how a line was tested, who reported a problem or which package a solution came from now say why the line is written that way, for example a column that is never null or a caller that never reads a key.

- **A contract or a consent is released in the languages that are ready, and a language left out keeps the version its readers accepted.** A release from the admin screens covered every configured language of a document that binds somebody, so one discarded or unreviewed translation held the release back until it was written again. It now covers every language whose draft is reviewed and matches its source, and always the source language, as it already did for an informational page. A language left out stays on the version it has live, so nobody is bound in a language they did not read: the gate reads the version of the reader's language, and a change notice goes to the people who agreed in a language that changed. The manager names the languages a release leaves out beside the button and in the confirmation dialog. When the source language is not ready, nothing is released.

- **A change notice writes its deadline and its effective date the way its reader writes a date.** "bis zum 30. September 2026" in German, "by September 30, 2026" in English, and so on in each of the seven languages, where every notice wrote the ISO form before. In a notice of a deemed consent the deadline is the core of the mail. The `toArray()` payloads of the notifications keep the ISO form, because a program reads those. A notice subject that carries the effective date (`notice_mail.subject_effective_date`) writes it the same way. In a language the date library has no data for, the ISO date stands in, so a deadline never goes out blank.

- **The WireKit views are served from `pushery/wirekit` 2.56.0.** From that release the kit's editor no longer reports its own version of a text as input when it loads, so opening a draft and saving it stores the text it was opened with, and the view no longer wraps the editor in an element that held that input back. With 2.49.x to 2.55.x installed, the default `auto` variant now serves the plain views; raise your constraint to `^2.56.0` to keep the WireKit ones.

- **The two hourly sweeps hold their overlap lock for 55 minutes instead of 120.** `legal-consent:dispatch-notices` and `legal-consent:close-objection-windows` run every hour, and a run that died holding its lock (a SIGKILL, an OOM, a lost host) kept the next hourly sweep from running as well. The lock now expires inside the hour. A run that takes longer than 55 minutes is overtaken by one that resumes: the notice sweep skips subjects that carry a proof row or whose notice is on its way, and the objection sweep deems nobody twice. The opt-in daily `legal-consent:prune` keeps its 120 minutes.

- **`legal-consent:doctor` says in one line that nothing is published yet.** A freshly migrated database, a CI database among them, used to get one line for every combination of document and locale, which read like a finding about the content: "Nothing is published yet: 5 documents × 7 locales, 35 combinations without a version." The combinations are still listed one by one once part of the matrix is published. The advice now follows the source: `legal-consent:publish --all --only-missing --editorial` for a source that holds its text, and writing and releasing the text for a source written by people, such as the drafts store. The exit code is unchanged.

### Documentation

- **The bundled Boost skill speaks only to the application it is loaded into.** Its introduction and the last item of its list of mistakes to avoid each carried a sentence meant for whoever writes the skill, and both are gone.

- **The retention page says that a failed ledger write puts the person into your log.** Laravel reports the failed statement with every bound value filled in, the IP address, the user agent, the subject's key and its `subject_token` among them, and `Consent::forget()` cannot reach a log. From `laravel/framework` 13.27.0 on, `mask_bindings_in_exception_messages` on the connection keeps the placeholders instead; the page shows where to set it.

- **`SECURITY.md` says how to keep this package's dependencies safe in your application.** It described the update automation of the development repository, which never reaches an application: the versions there come from its own `composer.lock`, kept current with `composer update` and checked with `composer audit`.

### Fixed

- **`Consent::forget()` says what stays in a notice body, and the delivery proof warns when a body names its recipient.** The contract promised that everything naming the person goes, while a notice row keeps its body: the text that was sent, hashed into a row nobody can rewrite. The shipped notices build it from the document alone, so it names nobody, but a notification class of your own may write the recipient into a line, and nothing said that the line survives an erasure. The contract and the retention guide now say so, and the proof logs a warning, once per notification class and process, when a body depends on its recipient.

- **A later version of a major keeps what the major asked for.** The gate, the banner, the notice sweep and `legal-consent:close-objection-windows` read the notice mode of the active version alone. An editorial fix or an info-only change published inside a major that went out as an active re-consent therefore ended its gate for everyone who had not accepted it yet, and a correction published while a change's notices were still going out, or while its objection window was open, ended those as well. The re-consent of a major now gates the whole major from the effective date of the version that opened it, the banner keeps an announced change until its date, and the sweep and the window close read every version of the active major.

- **A model mapped in `legal-consent.models` keeps the package's write guards even when its `booted()` does not call its parent.** The guards that keep a ledger row from changing, set its `created_at`, keep a version's notice mode in step with its legacy boolean, refuse a rewrite of a published version or the deletion of one that consents rest on, and freeze a published change description were registered in `booted()`. Laravel calls only the concrete class's `booted()`, so a subclass that declared its own, the way Laravel's documentation registers a global scope, lost all of them without a sign. They are registered by trait boot methods now, which run for every class in the hierarchy.

- **A registration retried after its transaction rolled back records its consent.** In a queue worker or a console command, where one request object serves many jobs, the mark that keeps the two registration paths from recording one account twice was kept by the account's key and outlived the rollback. A retry with the same key then created the account and wrote no consent record. The mark now belongs to the model instance both paths are handed, so a retry, which builds a new instance, records, and a long-lived process no longer collects marks.

- **The calendar months of § 675g BGB and the EECC are counted backward from the day the change takes effect, which itself is not counted.** A notice reaching the reader on 1 July counted as two months before a change in force on 1 September. Counted the way §§ 187 and 188 BGB count a period that runs backward, the two months end at the start of 1 July, so the last day in time is 30 June. Publishing and closing an objection window apply the same rule, so a deemed-consent notice delivered on that one day too late no longer binds by silence.

- **A version announced on a day already past freezes the period its readers actually got.** The lead-time check has measured such an announcement from the day of publishing since 0.43.0, but the version stored the date as written, and `notice_period_days` was derived from it: announced "on 1 February" and published on 1 March, a change in force on 10 May froze 98 days where its readers got 70. For a change that takes effect later, `announce_from` is now the day the periods were measured from. A version whose effective date has passed as well keeps both dates as given.

- **A deemed-consent notice that waited in the queue past its objection deadline is no longer sent.** Behind a backlog or a stopped worker, a notice queued before the deadline went out after it and told the reader they could object until a day that had passed, while closing the window counted it as late and bound nobody with it. The notice now checks the deadline when the worker picks it up, the same moment the notice sweep uses, and the subject is reported as one without a notice when the window closes.

- **Recording a consent for a subject without a key throws `SubjectWithoutKey` instead of writing a row that names nobody.** A model that is not saved yet got a row with no `subject_id`. No read for the subject found it, and it looked exactly like the row of an erased subject, so the retention sweep removed it as an orphan. Erasing such a subject was already refused. Reading for such a subject answers with nothing: `history()`, the latest action the gate reads, the subject token and the deemed-acceptance decision used to match `subject_id = null`, which found the rows of its type that an earlier release had written without a key. The guide to recording consent and the bundled Boost skill say to save the model first.

- **A whole-number setting given as a string now counts as its number.** `env()` returns every value as a string, and the age threshold, the notice periods, a document's `min_lead_days`, the two cache lifetimes and the three notification limits were read as integers only. With `'threshold' => env('AGE_GATE_THRESHOLD', 16)` and 18 in the environment, the age gate asked for 16; a notice period of 90 set the same way checked 60. A string that spells a whole number now counts as that number. Any other value still counts as unset, and `legal-consent:doctor` names the setting, because the package value then applies without a word.

- **A tenant resolver that answers with something other than a tenant id is refused instead of switching the separation off.** An answer that was neither an int nor a string counted as no tenant, so every tenant read and wrote the shared bucket and saw the documents and consents of the others. A backed enum now counts as its value and a `Stringable` as its string. Any other answer, a model among them, throws `UnresolvableTenant`, which names the resolver and the type it returned.

- **Under tenancy, a re-consent notice is no longer sent to a subject who agreed after the sweep.** The worker asked whether the subject had agreed in the shared bucket, because nobody is signed in there, and a subject of a tenant holds nothing in it. It now asks in the tenant of the version, the way the delivery proof is written.

- **A link inside the consent sentence of the plain checkboxes carries `rel="noopener noreferrer"`.** It carried `noopener` alone, so opening a document hosted elsewhere sent that host the address of the registration page. Every other link of the package carries both.

- **The WireKit checkboxes write the name of the wording dialog into the click handler as a JavaScript string.** It stood between two quotes in an attribute that is printed without escaping, so a field or a key with an apostrophe broke the handler, and the link opened neither the dialog nor the document.

- **The checks in front of the hand-written DDL and the version check anchor at the very end of the value.** A table prefix, a column name and a document version were matched with `$`, which also matches before one final line break, so a prefix ending in a line break passed the check and failed in the database driver with a syntax error instead of the package's own refusal.

- **`legal-consent:doctor` names a stale key without its value.** The published file is read with `env()` evaluated, so the value was the real one from the environment, printed into the log of the CI step the command is built for. A secret kept under an old key name, while rotating a key or after the package renamed one, was printed in the clear.

- **`legal-consent:doctor` names a `tamper_evidence_key` that holds fewer than 32 bytes.** It named a missing key and nothing about a key of a few bytes, which anybody holding a copy of the table can guess offline. A key written `base64:…` is measured by the bytes it decodes to.

- **The `X-Request-Id` of a consent record is taken only where the server side vouches for it.** A header that arrived straight from a client could name any request, and `ConsentContext` documented every field as a server-side signal. It now records the id when the application assigned it after the request arrived, or when it came through a trusted proxy, and its docblock says which fields the client supplies.

- **The notice sweep sends nothing for an informational page.** A row of that type claiming info push, from a restored dump or a hand edit, was mailed a change notice with a proof row for it, while the gate and the banner already refuse that row. The publisher never allowed the mode for the type.

- **A change entry whose subject names a party's role prints the party's name.** The facets carried the location, the purpose and the contact, never `partyName`, so the name was missing from the notice and from its hashed proof. It now leads the facets when it differs from the subject.

- **A line a notice formats as HTML is kept in the hashed proof.** The proof kept only string lines, so an `HtmlString` line that the mail rendered was missing from `notice_body` and its hash. It is recorded as the HTML it rendered.

- **An informational page flagged for registration is acknowledged only when its box was ticked.** The flag says the form can show the page, and nothing asked whether this request showed it or whether its box was ticked: no validation rule asks, because the page binds nobody. So the acknowledgment was written for an empty box and for a registration without a form. It now needs the page's own field, or the shared checkbox named in `registration_field`, present and ticked; a request without the field acknowledges nothing and logs a warning naming it.

- **A registration whose form showed an outdated version records none of its consents.** The check of the shown version ran per document while the documents were written, so a version released between page load and submit was refused after the documents before it were already in the ledger. It now runs before the first write, with the rule the manager applies.

- **`legal-consent:rerender` keeps what a reader agreed to.** The re-freeze compared the body alone and took the title, the acceptance sentence and the dates from the live source, so a sentence that had changed in the source went into a silent patch, and the patch was published as in force from the day of the re-render, whatever date the version it replaced carried. It now refuses a changed title or sentence, waits for a version that has not taken effect, and keeps the effective date of the version it re-freezes.

- **sqlens can lint every migration of the package.** Migration 000018 asked the database for a column type while sqlens captured it under `pretend()`, which answers no read, and the lint stopped there with an error. It now shows its change without asking. The four migrations that do nothing on a driver by design, 000014, 000022, 000029 and 000034, carry sqlens's `#[NoSqlOnDriver]` attribute with the reason, so `sqlens:lint` no longer reports them as migrations that produce no SQL. The package does not depend on sqlens: the attribute is read from the source, and without sqlens it costs nothing. If you lint copies you published, publish them again: `php artisan vendor:publish --tag=legal-consent-migrations --force`.

- **A document link that opens the wording dialog no longer announces a new tab.** With the dialog switched on, a screen reader heard "has popup: dialog" and "(opens in new tab)" together, and the link carried the new-tab arrow, although it opened a dialog. The new-tab hint is now heard only where script does not run, which is where the link really opens a tab, and the arrow is gone from these links. The page link in the dialog's footer still announces its tab. Publish the WireKit views again if you published them: `php artisan vendor:publish --tag=legal-consent-wirekit --force`.

## [0.43.1] - 2026-10-03

### Changed

- **The French confirmation before a consent is withdrawn follows the English text.** Its second sentence now reads « Cela prend effet immédiatement … », as the English one reads "It takes effect immediately …", instead of naming the withdrawal a second time.

### Fixed

- **A `0` or a negative number in `LEGAL_CONSENT_MAX_NESTING_LEVEL` keeps the shipped nesting level of 20.** At `0` CommonMark started no block at all, so every heading and list of a document rendered as plain text. `LEGAL_CONSENT_NOTICE_MAX_ATTEMPTS` and `LEGAL_CONSENT_NOTICE_REQUEUE_AFTER_MINUTES` hold to the same floor of 1 in the configuration, where the notice sweep already read anything lower as the shipped 3 and 1440; only code that reads these keys directly sees the change. A negative `LEGAL_CONSENT_CACHE_TTL` or `LEGAL_CONSENT_ENFORCEABLE_TTL` keeps the shipped lifetime, and `0` still caches nothing.
- **The configuration reference lists `LEGAL_CONSENT_NOTICE_MAX_ATTEMPTS` and `LEGAL_CONSENT_NOTICE_REQUEUE_AFTER_MINUTES`** among the keys a host can set from the environment, and says what a `0` does for each numeric key.

## [0.43.0] - 2026-09-28

### Changed

- **The WireKit views are served from `pushery/wirekit` 2.49.0.** The release dialog of the admin screen closes through the kit's `close-on-confirm`, first released in 2.49.0. With 2.47.x or 2.48.x installed, the default `auto` variant now serves the plain views; raise your constraint to `^2.49.0` to keep the WireKit ones. A variant pinned to `wirekit` below 2.49.0 still releases, but the dialog then stays open afterwards.

### Fixed

- **The admin screens address you informally in every language.** Six messages of the document editor still used the formal register in German, Spanish, French, Italian and Dutch, among them the hint for your own classification tag and four of the reasons a publish is refused, on screens that otherwise say du, tú, tu and je.

- **The Boost skill names every publish tag.** It described the umbrella tag as migrations and views only and never mentioned the script of the document dialog, the change-notice mail, or the migrations and views tags on their own. It now names all of them, with the script tag the dialog needs and the `post-update-cmd` line that keeps the published copy current.

- **The migration that keeps one active version per document no longer installs on MariaDB.** MariaDB is not a supported engine and every other install path refuses it, but this migration, run on its own, still added its generated column and unique index there. Its rollback still removes both, so a database that took them can shed them.

- **Publishing refuses a date that does not exist instead of moving it.** `legal-consent:publish` read `--announce-at`, `--enforce-at` and `--objection-at` with a parser that rolls an impossible date over, so `--objection-at=2026-04-31` published the 1st of May as the objection deadline, and the Markdown driver did the same with `announce_at`, `enforce_at` and `effective_at` in the front matter. These dates become part of the published version and cannot be corrected afterwards. Both now accept a calendar date written as `YYYY-MM-DD` and nothing else, as the document editor already did: the command stops before publishing and names the option, and the driver throws `InvalidDocumentDate` naming the field. A date written another way, such as `01.10.2026`, is refused the same way, so a source that used one needs it rewritten as `2026-10-01`.

- **A change notice that cannot be delivered is retried a bounded number of times, and never queued twice.** The notice sweep knew only delivered notices, so a subject whose notice was still in the queue was queued again by the next run, and an address the mail transport refuses on every attempt re-opened the version on every run and received a fresh in-app notice each time. The sweep now records each notice on its way and each failure, per subject and version, in the new table `legal_notice_attempts`. It skips a subject whose notice is on its way, retries one that failed until `notifications.max_attempts` (default 3) and then names the version and the number of unreachable subjects on every run, with a non-zero exit and the heartbeat `legal-consent:dispatch-notices.unreachable`, because the notice is still owed. A failure that arrives while the version is still being swept is counted as well, a queued notice that comes back neither delivered nor failed within `notifications.requeue_after_minutes` (default 1440) is queued again, and `notifications.max_recipients_per_run` now measures whom the run will send to rather than the whole audience. `legal-consent:renotify` forgets the attempts of the version, so every subject is tried again, and erasing a subject removes theirs. The dry run's middle count now reads "already proofed, queued or given up". Run `php artisan migrate` for the new table, and publish the migrations again first if you publish them. Until the table exists, the sweep behaves as before.

- **The consent middleware works with Livewire 3 again.** It asked the Livewire manager for `getUriPrefix()`, which only Livewire 4 has, so on Livewire 3 every gated request of a signed-in subject ended with an error before the middleware checked whether anything was owed. It now asks for each endpoint only where the manager has it, and Livewire 3's `livewire/` endpoints are let through by their fixed prefix as before.

- **A document in a language without an acceptance sentence is refused instead of published with the fallback language's sentence.** The acceptance sentence was looked up through the application's `app.fallback_locale`, so a Polish or Swedish document without its own `ui_wording` was published with the English sentence, frozen into the version and into every consent that refers to it. It is now looked up in the document's language only, and a regional locale such as `de_AT` or `pt-BR` gets the sentence of its language. A locale the package's translations do not cover stops the publish with `MissingAcceptanceWording`: add `lang/vendor/legal-consent/{locale}/wording.php`, or give the source its own `ui_wording`. `legal-consent:verify-documents` tells a sentence in another language apart again, and the testing fake resolves the sentence the same way.

- **`php artisan optimize:clear` no longer fails before the first `migrate`.** The package hooks `legal-consent:cache-flush` into it, and the command read the published locales from `legal_documents` without a guard, so on a fresh install, or in a build step without a database, the framework's command failed and the tasks after it did not run. The command now flushes the configured locales when that table cannot be read, says so, and succeeds.

- **The document editor offers "Mark reviewed" only where there is a draft.** On a locale nobody had written yet the button was shown, and pressing it ended in an error page instead of a status line. Both editor views now show it only for an existing draft, and the action answers a call without one with a status line. If you published the editor views, publish them again or carry the changed `@if` over.

- **"Mark reviewed" signs off the text that was shown, and nothing written after it.** The sign-off stamped whatever was stored when the button was pressed, so a machine translation that landed, or a second editor's save, between reading the draft and pressing the button became publishable under the reviewer's name, while the screen still showed the old text. `LegalDraftWriter::markReviewed()` now takes the revision the reviewer was shown, as `LegalDraftWriter::revisionOf()` names it, refuses a draft written since then with `LegalDraftChanged`, and stamps only the revision it read even without one. The editor passes the revision it holds and answers a refused sign-off with a status line, and it hides the button while a translation runs. If you published the editor views, carry the changed `@if` over.

- **The migrations install on MySQL with a table prefix.** Laravel's MySQL connection puts the table prefix in front of every index name it generates, and two generated names were 63 and 55 characters long before it, while MySQL refuses an identifier over 64. `php artisan migrate` therefore failed with any prefix of two characters or more, after the table had been created. Both indexes are now named explicitly and short. An existing installation keeps the names it has; nothing refers to them by name.

- **On MySQL, tenants and subjects that differ only in case, accents or a trailing space are kept apart.** Laravel's MySQL connection compares text case- and accent-insensitively and pads trailing spaces, so on MySQL alone two tenants such as `cafe` and `café` saw each other's consents, notices and drafts, and two subjects keyed `aB3x` and `Ab3x` were one subject at the gate, in the history export and in an erasure. A new migration, which runs on MySQL only, compares every `tenant_id`, `subject_id` and `subject_token`, and the identity of a legal document, as bytes (`utf8mb4_0900_bin`), as SQLite and PostgreSQL already do. Run `php artisan migrate`, and publish the migrations again first if you publish them.

- **On MySQL, a subject's consents are looked up in their index, and subjects with very large integer keys are kept apart.** MySQL compares a text column with a number by turning both into a floating-point number, and that is what happened to `subject_id`: `legalConsents()` bound an integer subject key as a number, and `whereHas('legalConsents')` and `withCount('legalConsents')` compared the integer key column with it directly. The `(subject_type, subject_id)` index therefore narrowed a lookup only to the subject type, so every read of one user's consents read every consent of that type, and two integer keys above 2^53 that differ by one compared equal, so one of the two subjects was handed the other's consents. The relation now binds the key as the text `subject_id` holds and compares it as text on MySQL, as it already did on PostgreSQL.

- **`legal-consent:prune` repairs the tamper chain as it goes, and sends its heartbeat only when the run is done.** The sweep collected every subject whose chain it broke, loaded every chain an earlier run had left broken in one list, and repaired them only at the end, so its memory grew with the number of subjects a run reached. The first run after the sweep is switched on, which removes years of records at once, could run out of memory after it had already sent its heartbeat: the monitor saw a normal run while `legal-consent:verify-ledger` reported the chains as broken, and with a large enough backlog every later run ran out of memory at the same place. The sweep now repairs each chain in the chunk that removes its last eligible row, heals the chains an earlier run left broken a page at a time, and sends its heartbeat last, so a run that dies sends none.

- **`legal-consent:prune` stays inside the smallest SQLite limit on bound values.** The sweep deleted in chunks of 1000 rows and bound each chunk's ids in one statement, while SQLite builds before 3.32, among them the system library of Ubuntu 20.04, refuse more than 999 bound values. On such a build the sweep failed on its first full chunk, so a table with a thousand expired rows was never pruned. It now deletes in chunks of 500, as the other sweeps do.

- **On PostgreSQL, a draft change description can be saved again and discarded.** The trigger that freezes a published change description also runs on every delete of a draft, and on PostgreSQL it skipped that delete without an error: `ChangeItems::discard()` reported success and left the draft in place, and saving a draft a second time failed on a duplicate item position, because the items it was replacing were never removed. A new migration corrects the trigger function in place. Run `php artisan migrate`, and publish the migrations again first if you publish them.

- **`hasAcceptedCurrentLegalMany()` gives the answer `hasAcceptedCurrentLegal()` gives, also for a retired document and for a 0.x document nobody accepted.** It compared the held major with the current one and nothing else. For a holding whose document was retired, the status map names the held major as the current one, so it answered `true` after the document was withdrawn, where the single-key method answers `false`, and a consumer deciding by it went on processing. For a `0.x` document it answered `true` for a subject who had accepted nothing. It now also requires an active document and a holding that exists.

- **The objection banner of a deemed change reaches the parties of the contract, and nobody else.** It compared the major version a subject holds with the change's, and the publisher allows a deemed change of a contract only as a minor version, so every party already held that major: the banner stayed hidden from exactly the subjects whose silence the objection window turns into agreement, and it offered an objection and a termination to subjects who had never accepted the contract. `ConsentBanner::deemedFor()` now compares versions and shows the window only to a subject who currently holds the contract at an older version.

- **`legal-consent:prune` refuses a retention period it would misread, and deletes nothing.** `retention_after_end` went unchecked into a date calculation, and PHP reads many plausible values without an error and wrongly: `3 Jahre`, `3y` or `12 hours` put the cutoff at or near the moment of the run, and `3 years ago` or `-3 years` three years in the future, so every superseded record counted as expired and was deleted. The sweep now requires the cutoff to lie at least a day in the past, fails with a message naming the value otherwise, and also accepts an ISO 8601 duration such as `P3Y`. `legal-consent:doctor` reports a value the sweep refuses.

- **With tenancy on, `legal-consent:prune` keeps a subject's current standing in every tenant.** The sweep treated a record as superseded when the same subject had a newer one for the same document and locale in any tenant. The same person in two tenants therefore lost the acceptance they hold in one of them, and its proof, as soon as they accepted in the other, and was asked for it again; the newest delivery notice went the same way. A record now counts as superseded only by a newer one in its own tenant.

- **`Consent::fake()` identifies a subject and a locale the way the real manager does.** The fake recorded a subject under its class name and answered a read without a locale for German, whatever the application configured. Under `Relation::enforceMorphMap()` a test was therefore green on a write that throws in production, a mapped model was recorded under its class instead of its alias, and with `default_locale` set to `en` `Consent::published('terms')` found nothing where the real manager finds the English text. A write without a locale recorded none, where the manager records the context's locale or the default. The fake now reads the subject through `getMorphClass()` and resolves a missing locale from the context and `legal-consent.default_locale`, as the manager does.

- **The WireKit re-consent screen no longer shows its submit button as busy before anything was sent.** The button carried `loading-target` without a Livewire action of its own, which WireKit reads as a loading state that is on from the first render: a spinner and `aria-busy="true"` at rest, and with WireKit 2.47.0, the lowest version this package supports, a disabled button, so a user could not submit the one screen they are held on. It now reports the wait the way the plain view does, only while the form is submitting. If you published the WireKit views, publish them again with `php artisan vendor:publish --tag=legal-consent-wirekit --force`, or give the submit button in your copy `wire:loading.attr="aria-busy" wire:target="submit"` in place of `loading-target` and `:disable-on-loading`.

- **The WireKit legal text manager spaces its legend with WireKit's own layout.** The legend and the two notes on review states carried a margin utility that only this package's views name, so your application's Tailwind build, which scans WireKit's views, never generated it and they sat without their spacing. They are now grouped in a `stack`. If you published the WireKit views, publish them again with `php artisan vendor:publish --tag=legal-consent-wirekit --force`.

- **The WireKit wording dialog scrolls a long legal text inside the dialog in your application too.** It capped its body with a Tailwind class that only this package's views name, and your application's build, which scans WireKit's views, never generated it. From WireKit 2.50.0 the dialog caps itself anyway; with 2.47.0 to 2.49.x a long text could make the dialog taller than the screen, with its top out of reach. The cap now uses a class WireKit's own views carry. If you published the WireKit views, publish them again with `php artisan vendor:publish --tag=legal-consent-wirekit --force`.

- **With tamper evidence on MySQL, two first consents at the same moment no longer fail one of them with a deadlock.** A chained write locks the subject's newest row, and for a subject with none yet MySQL locks a gap in the index instead. Two first consents whose tokens fell into the same gap each waited for the other's insert, and the one MySQL rolled back reached you as a `QueryException` (1213). That write is now tried again, up to five times in all. Inside a transaction of your own the package cannot retry it, because MySQL has rolled back the whole of it; Laravel then hands you a `DeadlockException`, and the retry belongs around your transaction.

- **On MySQL, the database refuses a second active version of a document again after an upgrade that failed halfway.** Migration 000025 adds a column and then a unique index on it, and MySQL does not roll DDL back. Where the index failed because two active versions of one document were stored, the column stayed, and the run after you retired one of them skipped the index as well and recorded the migration. That run now builds the index, and the new migration 000036 builds it for a database that already went through this. Run `php artisan migrate`; if two active versions of one document are still stored, 000036 fails the way 000025 did and succeeds once one of them is retired.

- **The wording dialog shows the legal text to a user the consent gate is holding.** With `EnsureLegalConsent` on the `web` group, as the quick start sets it up, the document fragment route ran behind the gate. For a user who still owed a text, the one who sees the dialog, its request was redirected to the consent screen, the dialog showed that screen instead of the text, and the redirect replaced the address the user had been on their way to with the fragment's. The fragment route is now always let through, like the consent screen and `logout`, and the dialog counts a redirected answer as a failure. If you published the script, publish it again with `php artisan vendor:publish --tag=legal-consent-assets --force`.

- **With tenancy on, `legal-consent:check-drift` checks every tenant, and the document commands take `--tenant`.** The console resolves no tenant, so check-drift read only the shared bucket and reported no drift for a tenant it never looked at, and there was no way to publish into a tenant from the command line. `check-drift` and `rerender` now work through every tenant that holds a document or a draft, and the shared bucket, as the sweeps do, or through the one `--tenant` names; drift and refusals name their tenant. `publish` and `changes` work in the tenant `--tenant` names, and say so when they work in the shared bucket instead. Where your console resolves a tenant itself, each command works in that one. Without tenancy nothing changes, and `--tenant` is refused.

- **A double opt-in confirmed twice at the same moment is recorded and announced once.** Two confirmations of one request, a double click or a mail scanner opening the link while the user does, both read the request as pending before either wrote, so each recorded a confirmation and fired `ConsentRecorded`. Measured on PostgreSQL and MySQL, every request confirmed that way got two. The check and the write now happen under a lock on the request, and the second confirmation throws the `NotConfirmableException` a repeated click already threw.

- **An objection that answered no pending change no longer keeps a subject out of every later deemed change.** `Consent::object()` on contract terms is offered at any time, and an objection recorded while no change was open counted against every deemed change announced after it: the subject was never bound by silence and never asked to accept either, although they had been notified and stayed silent. An objection now stops a fiction when it answers that change, recorded against the version being deemed or inside the objection window of an earlier deemed change the new one builds on. The period to object begins with the notice (§ 308 Nr. 5 BGB), so an objection before it answers nothing.

- **Confirming a release in the WireKit admin screen releases the set, and the dialog closes afterwards.** The confirm closed the dialog with a hand-written `x-on:click="close()"` next to its `wire:click`, which closes inside the click, before a handler registered after it has run; in the browser suite a scripted click closed the dialog and published nothing. The confirm is now WireKit's `alert-dialog.confirm`, and the dialog closes through `close-on-confirm` on the task after the click, once Livewire has the action. The browser suite presses the confirm with the pointer and checks that the set was released.

### Security

- **`legal-consent:prune` and `Consent::forget()` no longer re-link a tamper chain that was changed outside the package.** Re-linking recomputes every moved link with `tamper_evidence_key` and records fresh macs. The prune did it for any chain whose first link pointed at a removed row, and the erasure for every chain it touched, so anyone able to write to `legal_consents` could delete a subject's first row, add a row of their own, and have the next nightly prune turn it into a correctly keyed one that `legal-consent:verify-ledger` reported as intact. Both now check a chain first, as the verifier does: every link after the first must hold, the newest row must match its mac and the opening row its root proof. A chain that fails is left as it is. The prune skips it, expired rows included, and exits non-zero; the erasure still erases it and reports it in the new `SubjectErasure::$unverifiedChains`. The prune now removes and re-links each chain in one transaction, so a run stopped halfway leaves no broken chain behind.

- **`Consent::forget()` removes the old macs of the rows it erases.** It recorded each rewritten row's new mac beside the old one, and the old one is a hash over the row as it was, personal data included. Every other input still stands in the rewritten row, so without `tamper_evidence_key` the erased subject id could be recovered by trying ids against the old mac. The erasure now removes those macs before it records the new ones; `subject_erased_at` stays the trace of the rewrite.

- **A deleted boundary marker is reported, and no longer stamped again by the package.** `legal-consent:verify-ledger` exempts rows below the chain-root and the record-mac boundary from two of its checks, and each boundary is a row in `legal_ledger_markers`. Anyone able to write to the tables could slip in a forged row, delete both markers and wait: the next consent stamped new markers at the highest id, with valid proofs, above the forgery, and the verifier reported the ledger intact. The package now stamps a marker only while no root proof or mac exists yet, and the verifier reports a marker that is missing while they exist as a break.

- **Rows inserted below a ledger boundary with a chosen id are reported.** `legal-consent:verify-ledger` exempts the rows at or below the chain-root and the record-mac boundary from the root-proof and the missing-mac check, and it treated unchained rows at or below the first chained one as history. It read all three off the id, which whoever inserts a row chooses: a forged row with id `-1` (PostgreSQL and SQLite take one), in an unused gap or under an id the retention sweep had freed landed in the exemption without a key, and the gate counted it. Each boundary now records how many rows lie at or below it, `legal-consent:prune` lowers that count by the records it removes there, and the verifier reports more than that, and any id below 1, as a break. While a boundary or its count does not verify, `legal-consent:prune` removes no consent record and fails. A new migration records the count for the boundaries an installation already has. Run `php artisan migrate` with `tamper_evidence_key` in place, and publish the migrations again first if you publish them; until it has run, `verify-ledger` reports the missing count and `legal-consent:prune` leaves the consent ledger alone.

- **A deemed acceptance is recorded only against a notice delivered by the objection deadline.** `legal-consent:close-objection-windows` bound a silent subject against any delivered notice for the version, including one that arrived after the deadline: a backed-up queue, a stopped worker or a re-notify after the window produced a proof row, and the next run recorded a `DeemedAccepted` row for a subject who never had a period to object in (§ 308 Nr. 5 lit. a and b BGB). Only a notice delivered by the deadline counts now. A subject whose notice arrived later is reported apart, with the heartbeat `legal-consent:close-objection-windows.late`, and keeps the window open, because they need a new version with a new objection deadline. `legal-consent:dispatch-notices` no longer sends a deemed-consent notice once its objection deadline has passed: it sends nothing for that version and names it on every run with a non-zero exit and the heartbeat `legal-consent:dispatch-notices.expired`, and the dry run says the same. The messages of both commands now point to a new version rather than to sending the notice again.

- **A subject the mail channel cannot reach gets no delivery proof.** The mail channel sends nothing to a subject without a mail address, or when a `MessageSending` listener cancels the message, raises no error and fires `NotificationSent` all the same. The delivery proof listener wrote its `legal_notices` row on that event, so such a subject held the proof of a notice they never received, and `legal-consent:close-objection-windows` recorded a `DeemedAccepted` row for them. The row is now written only when the mail channel hands back the message it sent. Otherwise the attempt counts as failed: the subject is tried again like one whose mail the transport refused, is reported as unreachable after `notifications.max_attempts`, and is never deemed without a proof. A replacement for the `mail` channel that returns something other than a sent message writes no proof either.

- **A notice period is measured from the first day the notice can go out.** The publisher measured the minimum period from the announcement date as given, and that date may lie in the past, while `legal-consent:dispatch-notices` sends nothing before the version is published. A deemed-consent version published today with an announcement two months back therefore passed with its objection deadline already behind it, and a scheduled change with a backdated announcement took effect a day after its only notice. An announcement dated on a day already past now counts as today for the period, for every mode; the date itself is stored as given. A per-document `min_lead_days` below zero counts as no period, as a configured period below zero already did: below zero it let an objection deadline fall before the announcement.

- **The consent settings screen offers a withdrawal only for a consent the subject still holds.** `ConsentPresenter::settingsFor()` read the gate's fold directly, which keeps a 0 for a document whose latest action ended it and for one only ever declined, and tested it with `isset()`, which is true for 0. After a withdrawal the screen offered to withdraw again, a consent only ever declined got a withdraw button, and a click wrote another withdrawal into the ledger and reported success. For a document at major version 0 it also called a withdrawn or terminated consent held. The screen now reads what the subject holds as the gate reads it, `Consent::statusFor()` reports a 0.x document as outstanding for a subject who never accepted it, as the gate does, and a re-consent notice checks the same holding in the queue worker. `ConsentGate::holdingsOf()` derives that holding from a standing already read.

- **A registration under multi-tenancy is recorded in the tenant of the account being registered.** The documented tenant resolver reads the signed-in user, and a new account is not signed in while its registration consents are recorded, so the recorder read the documents and wrote the rows in the shared `''` bucket. Where the documents exist only per tenant, a registration that sent a mandatory checkbox failed with `UnrecordableConsentException`; where shared documents exist, the rows were written outside the account's tenant, the gate asked again after the login, and `history()` left them out of the Art. 15 export. `TenantContext::resolveSubjectUsing()` now tells the package the tenant of a subject, and the registration recorder pins it around the read and the writes while the request itself names no tenant. A resolver that reads the tenant from the request, such as a domain, already works for a guest and needs nothing more.

- **A queued listener of a ledger event puts no personal data on the queue.** `ConsentRecorded`, `ConsentWithdrawn`, `ConsentObjected`, `ConsentTerminated` and `ConsentConfirmationRequested` carried the consent row without `SerializesModels`, so a listener implementing `ShouldQueue` serialized the whole row onto the queue, with the IP address, the user agent and the request id, and a failed job kept it in `failed_jobs` with no expiry, where `Consent::forget()` never reaches. The five events, `LegalDocumentPublished` and `NoticeDispatched` now serialize their model by its key, and a queued listener reads the row back when it runs: after an erasure it reads the erased row, and after the retention sweep removed the row the job fails with `ModelNotFoundException` unless the listener is marked `#[DeleteWhenMissingModels]`.

- **A queued translation runs in the tenant it was asked for in.** With multi-tenancy on and `translation.queue` set, the worker ran with nobody signed in, so a resolver that reads the signed-in user placed the whole run in the shared `''` bucket: the source was looked up there, and a translation overwrote the operator's shared draft and set it back to unreviewed, while the tenant that pressed the button got nothing. One running marker per `(key, locale)` also let one tenant's run swallow another tenant's press. The editor now passes its tenant to `TranslateLegalDraft`, the job pins it around the whole run, and the running marker is kept per tenant. A job queued by an earlier release runs as before.

- **A change description keeps a less-than sign.** The description of a change ran through `strip_tags()`, which takes a `<` followed by anything but a space for the start of a tag and drops everything after it: "Der Mindestbetrag sinkt auf <100 EUR" was stored and sent as "Der Mindestbetrag sinkt auf", and "Hosting<EU> GmbH" as "Hosting GmbH", in a notice the law requires and without leaving the line empty for the release check to catch. The headline, the impact and every item field now keep what was written and only collapse whitespace. Every place the description is shown escapes it: the notice renders it into mail lines, and the proof row stores the text as written.

- **A deemed-consent notice promises a free termination only where the version offers one.** The notice sent the line "you can terminate the contract free of charge until …" to every recipient, whatever the version said, while the certification of the same notice, the banner and the stored version treated it as conditional. A version published without `offers_termination` therefore went out, on a durable medium and hashed into the proof, with a promise the operator never made. The line now appears where the version offers termination or an adverse entry owes it, the same condition the certification reads.

- **An information-only contract notice with an adverse entry states the free termination.** The rule that an adverse entry (`removed`, `extended`, `restricted`) makes the free-termination line mandatory held only for deemed-consent notices, although an information-only contract change binds on silence as well and the documentation stated the rule for both. Such a notice went out without the line and was certified complete. It now carries the line and is refused certification when the line does not resolve. A re-consent notice asks for agreement and binds nobody by silence, so it stays without one, and the documentation says so.

- **A subject whose morph alias is a number can be erased.** Laravel returns a numeric morph alias such as `'404'` as an int, and `Consent::forget()` handed it to a string parameter under strict types: the Art. 17 erasure ended with a `TypeError` before it erased anything, and the refusal of an over-long subject key ended the same way instead of naming the key. Every read of the morph class in the package now casts it to a string, and the suite holds every call to that rule rather than only the ones inside a closure.

- **The statutory periods of § 675g BGB and the EECC are counted in calendar months.** The publisher checked the two months of § 675g Abs. 1 BGB and Art. 54 PSD2 as 60 days and the one month of Art. 105(4) of the EECC as 30 days, which falls short of the law whenever the months before the end have 31 days: a payment change announced on 2027-07-03 for 2027-09-01, and an EECC change announced on 2027-07-02 for 2027-08-01, were published. Both regimes are now also checked on the calendar, and a refusal names the days the months come to. The configured day counts stay the floor that config and an override are measured against.

- **`Consent::registrationChecklist()` without a locale answers for the application locale.** It resolved a missing locale against `default_locale`, while the registration rules and the recorder read the application locale. An English application that keeps the shipped `default_locale => 'de'` therefore showed the German acceptance sentence while the recorder froze the English one, and where the terms were published in English only the checklist was empty while the rules required them. The three now resolve the same documents. Pass a locale to keep the old behavior.

- **Legal texts keep a script link out whichever libxml parses them.** The sanitizer checked a link's scheme in the value its parser returned, and libxml up to 2.13 leaves an HTML5 character reference such as `&colon;` or `&Tab;` in that value as text, so `javascript&colon;alert(1)` showed no scheme and the link was kept. What made it harmless was only the serializer writing the `&` as `&amp;`. The check now decodes character references first, and the decoded value has to pass as well.

- **Two first writes for one subject at the same moment carry one token.** A subject's token was looked up before the first row that carries it was stored, so a consent in a request and a notice in a queue worker, or two consents from two tabs, each found none and minted one of their own. Measured on PostgreSQL and MySQL, every subject written that way got two, `legal-consent:verify-ledger` reported the second chain as forged, and once an erasure had removed the subject reference nothing tied the delivery proof to the consent it proves. The new table `legal_subject_tokens` holds one row per subject and tenant with their token. Every write takes that row first and reads the token from it, so a second write for the same subject waits until the first has committed, also inside a transaction of your own. A confirmation of a double opt-in takes the row before anything else as well, so on MySQL it and another write for the same subject now wait for each other where they used to deadlock. An erasure deletes the subject's rows, and `legal-consent:prune` deletes a row whose token no record carries any more. Run `php artisan migrate` for migration 000037; until it has run, writes get their token as before.

- **An erasure takes in a record written for the person while it runs.** `Consent::forget()` read the person's records without a lock and rewrote only those it had read. A consent or a delivery proof written for them at that moment kept naming them, carried the token of the erased records, which tied those back to the person, and linked to a hash the erasure had changed, so `legal-consent:verify-ledger` reported a broken chain. Measured on PostgreSQL and MySQL. The erasure now takes the person's rows in the token registry before it reads anything, also where their records predate the registry, and reads the records with locking reads until two reads agree. A write that is under way finishes first and is erased with the rest; one that starts meanwhile waits and is stored afterwards under a new token. `legal-consent:prune` reads a chain the same way before it re-links it: on PostgreSQL a record appended while it waited was left out of the re-link and broke the chain.

- **Silence binds a subject only if their notice left them the whole objection period.** `legal-consent:close-objection-windows` counted every notice delivered by the objection deadline, so one that arrived shortly before it, behind a queue backlog or a retry, bound its recipient after a few days or hours to object. § 308 Nr. 5 BGB requires a reasonable period with the warning at its beginning. The period a deemed-consent version is published with is now stored with it (migration 000038), and each subject is measured against it from the day their notice was delivered: in days from the start of that day, and on the calendar for a regime the law counts in months. A subject whose notice came too late is reported as late and not deemed. A version published before the migration is measured against the configured period, but never against more than the window it granted from its announcement. Run `php artisan migrate`.

## [0.42.4] - 2026-09-25

### Fixed

- **`publish --all` no longer reports a stand-in that no reader is shown.** When the file of a published translation was gone, the command said its readers get another language's version and exited 0. They were still shown the translation's active version, because a reader is answered from their own language first, and no later change of the text could reach them. The run now fails that language with exit 1 and names the version its readers keep, and the dry run does the same.

- **A document whose key is a number reaches registration.** A registry key like `'2025'` is an int once PHP holds it as an array key, and the service provider dropped it from the registry it hands the registration rules, the checklist, the recorder and the content sources, without a word. The document could be published and enforced while registration never asked for it. The provider now keeps every entry that has a definition, as the bulk publish and the doctor already did.

## [0.42.3] - 2026-09-23

### Fixed

- **Under Octane, the package's services build from the request's container.** The service provider wired its shared services from the application as it was at boot, while Octane resolves each request in a copy of it. A custom content source a request bound, or any service it replaced, was therefore invisible to them. The services now take the container Laravel hands their binding. `SourceFactory` is no longer shared: each resolution builds a fresh one, bound to the container that asked for it. Outside Octane the services behave as before.

## [0.42.2] - 2026-09-23

### Fixed

- **A page opened while its draft is being translated takes the translation when it lands.** Only the page that pressed Translate used to wait for it. A second admin's editor, or the same one after a reload, kept the text it had opened with while its preview already showed the translation, and a save wrote that text back over the translation. Every page open on the draft now takes the result, or says that the run failed. A page also tells from the draft's revision whether the run wrote anything, so a run that ended without writing is no longer announced as a translation when another page read its failure first or its marker ran out.

- **Translate no longer starts a second run of the same draft.** The button stayed enabled while a queued translation ran, and a second press dispatched a second job, which a translator that bills per call charges twice. Both views disable the button while a translation runs and label it with the wait, and a press that arrives anyway is answered with a sentence instead of a job. The two new lines exist in all seven languages.

- **The WireKit editor saves only what a person typed.** WireKit's editor writes its own serialization of the text into the field once it has loaded and reports that as input, so the first save stored the engine's version even when nobody had edited anything. Where the two differed, the draft went back to unreviewed and to authored. The WireKit view now holds back an input that no key, pointer, paste or drop preceded, under both Alpine builds.

- **The discard confirmation names the language.** It read "The draft for es will be deleted" under a heading that names the language through `NamesLegalTexts`.

## [0.42.1] - 2026-09-23

### Fixed

- **The text editor offers a release with an objection window only for a contract's terms.** It offered the form for a privacy notice and a consent as well, and the publisher refuses a deemed change for both: a privacy notice is acknowledged, and a consent is never deemed. So the button could only fail there. `DocumentType::allowsDeemedConsent()` holds the rule, and the editor and the publisher both read it. A view published before this release keeps showing the form until it is published again.

- **The admin screens word the publisher's refusals in their own language.** A refusal the editor or the overview can reach appeared as the publisher's English sentence, with the document's configuration key: a version below the active one, a re-consent that keeps the major, a major raised under a release with an objection window, the same text released again in another mode, a major another language carries under another mode, a document whose registry entry turned informational, and an objection deadline on the effective date. `LegalPublishRefused` now carries a `PublishRefusal` reason and the values it was built from, the screens word it from those and name each language through `NamesLegalTexts`, and the seven new lines exist in all seven languages. The exception message for logs is unchanged, and a refusal only the command line can meet keeps its English sentence.

## [0.42.0] - 2026-09-23

### Changed

- **The editor's release with an objection window needs all three dates and a regime.** An empty announcement date used to default to the moment of the click, and a change without a regime was measured against the tunable default alone, so a window nobody chose could go out for a change that binds people by their silence. The editor now refuses the release and names every empty field in the screen's language. A date it cannot read is named the same way, where the line used to carry English field names inside a translated sentence. The change class and the two switches stay optional, and both views mark the four required fields.

- **An informational page is released in the languages whose draft is ready, and always in its source language.** A translation that was written but not reviewed, or whose source moved on after its review, used to hold the whole page back, so a corrected imprint stayed off the site until somebody reviewed a translation nobody was waiting for. Such a language now keeps the version it has live, or serves the default locale where it has none. When the source itself is not ready, the release covers the source alone and names its reason, and a page with no text at all blocks on its source instead of on every configured language. The same holds for an acknowledgment with `locale_fallback`, and `LegalDraftSet::releaseLocales()` gives your own screens the same answer.

### Fixed

- **The editor's refusal of an objection window names the document the way your application does, and in the screen's language.** A window too short to bind named the document by the package's title, the one line on the screen that did not ask your `NamesLegalTexts` binding. A window whose announcement falls after its effective date showed the refusal's English sentence inside a translated line. Both are worded from the refusal's values now: `NoticeTimelineInvertedException` gains `label()` and `replacements()` like `LeadTimeTooShortException`, and the new `notice_timeline_inverted` line exists in all seven languages. The exception messages for logs are unchanged.

- **A text can be released more than once from the package's screens.** The editor's release with an objection window derived no version, so a first release went out as `0.0.0`. The overview derived one and left it on the source draft, and the next release of a changed text was refused with `Version 1.0.0 … already exists with different content`, while neither screen has a field to change the number. The release now derives the version inside its own transaction whenever the draft carries none, or carries one that a released language already has with other text. A version you set with `LegalDraftWriter::setVersion()` and have not released yet is kept, releasing an unchanged text again publishes the version it already has, and a refused release leaves no version behind.

## [0.41.2] - 2026-09-23

### Fixed

- **The text editor offers a release with an objection window only where silence can bind.** For an informational page (`legal_basis => 'informational'`, such as an imprint or a cookie policy) the editor showed the whole form under the text: three dates, the regime, the change class, two switches and the button. The publisher refuses every such release, because an informational page binds nobody, so the button could only fail. Both the plain and the WireKit view now leave the form out for those documents and keep it for every other one. The component passes the views a new value, `offersDeemedRelease`, and a view published before this release does not read it.

## [0.41.1] - 2026-09-22

### Fixed

- **A queued translation runs as the admin who asked for it.** A worker has nobody signed in, so a translator that bills or limits per user read nobody: the translation was attributed to no one and ran past any per-user limit. The job now carries the identifier of the acting admin and the guard the editor read them from, signs that user in for the translator call alone, and restores the worker afterwards. `LegalTextTranslator` is unchanged, so a translator that reads the signed-in user needs no new parameter. An admin who is gone by the time the worker runs, or a job queued before this release, translates unattributed rather than failing.

## [0.41.0] - 2026-09-22

### Added

- **A registration form that builds its sentence per request can hand it to the recorder.** `recordRegistrationConsent($user, $input, shownWordings: [...])` and `RegistrationConsentRecorder::record()` take the sentence the form showed next to each document, and the proof freezes that sentence instead of the configured `registration_wording`. A line that names only the texts published in the reader's language differs per language, so one configured sentence was the wrong proof in all but one of them. A document you leave out keeps its configured sentence, and an informational page flagged `acknowledge_at_registration` needs no configured sentence of its own when the request carries one. The `Registered` listener has no request-time sentence and keeps freezing the configured ones.

- **The package's models are replaceable.** Map any of the six models to your own subclass in the new `legal-consent.models` config key, and the package uses that class on every path: every query, every row it writes, and the relations between its models. A class that does not exist, or does not extend the package class, is ignored in favor of the package class. `LegalConsent::model()` and `LegalConsent::resolve()` give your own code the same answer.

### Changed

- **`acknowledge()` stores the sentence you pass without asking for a configured one.** A page flagged `acknowledgeable` no longer needs an `acknowledgment_wording` for the call to go through: the ledger stores the caller's sentence, so a configured one was a line it never held. A blank sentence is refused instead, with `NotAcknowledgeableException`. `RegistrationAcknowledgment::covers()` answers the flag alone, and the consent status map lists such a page like any other flagged one.

- **The six models are no longer `final` and name their tables.** Without an explicit table Eloquent derives it from the class name, so a subclass called `HostConsent` would have looked for `host_consents`. The names are the ones the migrations have always created.

## [0.40.0] - 2026-09-21

### Added

- **An acknowledgment can fall back to another language.** Set `'locale_fallback' => true` on its entry and a reader of a language nobody has translated yet is shown the version the gate already holds them to, from `fallback_locale` and then `default_locale`, instead of an empty page next to a gate that points at it. A release of such a document covers the languages that have a text, and the dialog names the language the text is in. A contract and a consent bind, so they never fall back, whatever the entry says, and `legal-consent:doctor` fails on an entry that asks.
- **The gate lets the routes named for data-protection rights through.** Name the routes where a subject exports or deletes their data in `middleware.rights_routes`, the page that holds the button as well as the action behind it. Access, portability and erasure do not depend on accepting a new text, and until now the gate stood in front of them while a document was outstanding. `legal-consent:doctor` notes a gate with none named and fails on a name that is no route.

### Documentation

- **The published config file now says how a copy of it is merged.** A note at its top lists what is worth knowing before a copy is shortened: a key added inside a published block arrives with its default, a list such as `routes.api_middleware` is taken whole rather than merged by index, the set of `documents` stays the one you published, an explicit `null` stays `null`, and a cached configuration is not merged at all until `config:cache` runs again. Two comments in the file, the route file, the doctor command and the doctor's page in the documentation still described the flat merge this package stopped using, and said that a key added inside a published block never arrives. They now name the one case where a new key really does not arrive: a configuration cache built before it existed. The doctor's page also advised copying a missing key into your file, which would freeze today's default there; it now says to rebuild the cache instead.

### Fixed

- **`legal-consent:publish --all` no longer fails over a translation its reader does not need.** An informational page published in one language, and now an acknowledgment that may fall back, made the run exit 1 for every other configured language, although their readers are shown the published version. Such a language is named with the one it reads from and not counted as a failure. A missing translation of a contract or a consent still fails, and so does a document with no text in any language.
- **The doctor no longer reports a language as empty when its reader is shown another one.** An informational page's untranslated languages were listed under "no published version" although the read path serves the default-locale version, and the report said the read path never falls back.
- **The wording dialog names its document once.** Its header carries the title, and the fragment inside it opened with the same title as a heading directly underneath. The dialog now asks the fragment route with `heading=0`, which leaves the title out and keeps the version line a reader agrees to. Without the parameter the fragment keeps its heading, so a caller showing it where nothing else names the document gets what it got before.

## [0.39.0] - 2026-09-21

### Fixed

- **The wording dialog shows its text under Alpine's CSP build, where it never did, and it always carries a way to the page.** The dialog filled its body with `x-html`, which the CSP build refuses before it reads any expression (`Using the x-html directive is prohibited in the CSP build`), so every release since 0.36.0 opened onto an empty box under that build — and the anchor that opened it had already swallowed the click, so the text a consent rests on was out of reach before the reader agreed. The script now puts the published, already sanitized text in through a ref. The dialog's footer carries a link that opens the document as a page, in a new tab, in every state: while the text loads, after it failed, and when the body stays empty because the published script is missing or older than the view. `legal-consent::ui.dialog_failed` is one sentence in all seven locales, because the link it pointed at was the one that opened the dialog, and `legal-consent::ui.dialog_open_page` is new. **Re-publish the script** (`--tag=legal-consent-assets --force`), and the WireKit stub if you published it — until then the dialog opens without its text; see UPGRADE.md.
- **Every document named in a grouped consent sentence opens in a dialog of its own.** The grouped control rendered its member links without the dialog trigger, so the one control that names several documents sent the reader out of a half-filled form to read them, while a document standing alone opened in a dialog. Each member now gets its own dialog and its own name, including a member the sentence does not name and that gets the separate link beside it.

## [0.38.0] - 2026-09-20

### Fixed

- **The WireKit stub emits its dialogs after the field stack, not inside it — one wrapper per document used to cost a full gap.** Every dialog was rendered where it was built, which made it a flex sibling of every field in the `gap="md"` stack. That is invisible in the markup and expensive on screen: WireKit's outer modal node carries the Alpine state and **no** `x-show` — what hides is the box inside it — so the wrapper is a *visible* child of height zero, and a flex container hands a zero-height child its whole gap anyway. Measured in a consumer that had built the same construction itself, on a form with six published documents: the space between the first checkbox and the second read `20` against `9` for the pair below it, because only a document **with a page** gets a dialog and the grouped sentence named four of them — four zero-height children and five gaps. It was reported from the screen twice, the second time as "still". ⚠️ **Moving them one level out is not enough, and that was measured too:** after the group but still inside a container that has a gap, the last pair went from `17` to `33` — one uneven gap traded for a coarser one. The only thing that fixes it is a container with **no** gap, so the view now brings its own root element; a published stub has no page root to reach for. That root replaces the stack as the view's single child, so a caller sees exactly what it saw before and `legal-consent-fields` stays where a consumer's CSS expects it. A dialog is addressed by **name**, so moving it changes nothing about opening one. ⚠️ **What the new arm proves is the nesting, which is what a render can answer** — whether a nesting costs pixels is a question for a layout engine, and this package already asks that in a real browser where it matters. The pixels above are the consumer's measurement; the arm holds the structure they came from, so it cannot quietly return.

## [0.37.0] - 2026-09-19

### Added

- **Seven hardening keys can be set from the environment, and every numeric one is validated before it is trusted.** `markdown.allow_unsafe_links`, `markdown.max_nesting_level`, `cache.ttl`, `cache.enforceable_ttl`, `notifications.max_recipients_per_run`, `routes.api_throttle` and `routes.web_throttle` were reachable only by publishing the config — and publishing **freezes** every other default in that file, including a security default this package tightens later. They now read `LEGAL_CONSENT_ALLOW_UNSAFE_LINKS`, `LEGAL_CONSENT_MAX_NESTING_LEVEL`, `LEGAL_CONSENT_CACHE_TTL`, `LEGAL_CONSENT_ENFORCEABLE_TTL`, `LEGAL_CONSENT_MAX_RECIPIENTS_PER_RUN`, `LEGAL_CONSENT_API_THROTTLE` and `LEGAL_CONSENT_WEB_THROTTLE`. The numeric ones go through `filter_var(…, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE)` and fall back to the shipped default, never to `0` — a cast would turn a typo in `.env` into a **zero** ceiling, which for most of these means no ceiling at all — and the boolean one is read with `FILTER_VALIDATE_BOOL`, so `false`, `0` and `off` all switch it off and anything unparseable leaves it off. Every default is unchanged, so an installation that sets none of them behaves exactly as before. ⚠️ **The advance-notice minimums under `notice_periods` are deliberately NOT among them.** They are floors fixed by statute — § 675g Abs. 1 BGB / Art. 54 PSD2, Dir. (EU) 2018/1972 Art. 105(4), the § 308 Nr. 5 benchmark — so the only movement an environment variable could buy there is downward, out of a file nobody reviews. A longer period stays a per-document `min_lead_days`, which may only ever lengthen.

- **The release button asks this package which version the release carries, instead of leaving the field empty.** `LegalDocumentReleaser::nextVersionFor()` has answered that since 0.34.0 — the next major for a notice mode that gates, the next minor for one that does not — and the shipped manager did not call it. The version came off the draft row, and nothing in this package ever wrote that row: `LegalDraftWriter::setVersion()` had no caller outside the suite, so the field stayed `null` unless a consuming application reached for it. That is the wrapper this package exists to make unnecessary, and it was the only reason one consumer still carried theirs. **It stamps, it does not enforce**: a version already on the row is a deliberate answer and is left exactly where it was written, and the publisher still refuses an impossible one. What changes is only which answer arrives when nobody gave one. ⚠️ **The reason this is worth more than a default:** the consumer's own derivation always took the next major. A privacy notice goes out under a mode that gates nobody — its major rose anyway, and every account then displayed as having accepted an older version, over a change nobody had been asked about. Deriving per mode ends that class, and a number typed by hand reproduces it one operator at a time.

- **A document can name the form field that evidences it, so one control may cover several pages.** The ledger learned in 0.36.0 to freeze the sentence a collective line showed, and that was half the feature: one checkbox is one field, but the validation rules, the checklist your form is built from and the evidence check each kept deriving `legal_{key}` per document. A consumer with an ordinary "I accept the terms and have read the privacy policy" line had two ways through, and both are wrong on a surface whose entire product is the proof of a human action — render a field nobody sees so the rules find something, or accept a warning on every single registration whose own hint names a completely different cause. `registration_field` is declared per document, read from one seam all four sites now share, and a registry that declares none behaves exactly as it did. ⚠️ **Documents behind one control collapse into one rule only while they agree.** A mandatory document and a real consent cannot share a control: the first needs `accepted`, and requiring the second is precisely the coupling Art. 7(4) forbids, so there is no truthful single rule and that registry is refused where it is read rather than resolved to whichever document was reached last — the silent version of this is a consent that was never freely given, sitting in the record that exists to demonstrate it was. **The hidden content-hash field stays named after the DOCUMENT**, because it carries one version's fingerprint: four pages behind one checkbox render one control and, if you want the accept-time guard, four hidden fields; naming them after the control would collapse four fingerprints into one name and guard whichever was written last.

- **The matrix legend explains the two review words instead of repeating them.** It mapped a short form onto a long one, so "Draft" was explained with "Draft" — identifiers, not explanations. Two sentences now sit under it, and the half that matters is the second one of the first: reviewing publishes nothing. On the one screen whose whole product is that a person vouched for these exact bytes, "Reviewed" reading as "done, live" is the most expensive confusion available, and it goes wrong in both directions — a text believed live that is not, or a release pressed because it seemed to have happened already. The second sentence answers what follows immediately, why the release waits while your own language is finished, and that answer lived only behind the confirm dialog, which nobody opens while they still have the question. **Both trees carry it**, and either sentence is dropped by overriding its key with an empty string. Reported as a capability a consumer was about to lose when they retired their own copy of the view — the class that disappears in silence, where nothing goes red and the only evidence is the diff somebody is deleting.

### Changed

- **Four packages the shipped code imports directly are now declared in `require`: `nesbot/carbon`, `symfony/console`, `symfony/http-foundation` and `symfony/http-kernel`.** They were reached only through `laravel/framework`'s own dependency tree, so nothing about resolution changes -- the lockfile holds 181 packages before and after, and no consumer installs anything new. What changes is who promises their version: an undeclared import is one Composer may resolve below what this code calls, and the failure then surfaces as a missing method in a class this manifest never names. Each floor is the **base of its major** -- `^3.0` and `^7.0 || ^8.0` -- rather than the tighter constraint `laravel/framework` happens to carry today, because a floor decides who may install this package and a later minor would shut out an application the code runs on perfectly well. The imported classes are old enough for those bases: `Carbon\CarbonImmutable`, `CarbonInterface` and `Carbon\Exceptions\InvalidFormatException` predate Carbon 3, `Symfony\Component\Console\Attribute\AsCommand` arrived in Symfony 6.1, and the two HttpKernel exceptions and `HttpFoundation\Response` predate Symfony 7 by many majors.

- **`ext-ctype` is no longer required.** Nothing in the shipped tree calls into it: the only `ctype_` left is a comment in a backfill migration recording that it *used to* be the check there, before `subject_id` stopped being an integer column. A required extension nothing calls is an install requirement a consumer pays for and gets nothing from -- on a PHP build without it, this package refused to install over a function it never runs. The other six extensions are unchanged and each is still called.

### Fixed

- **The admin overview armed its release button over a release the releaser then refused.** `LegalDocumentReleaser` refuses a document whose text does not come from the draft store, with a reason that says exactly that. The readiness the overview builds from asked per locale about drafts, about review and about staleness — and never about the source. For a document configured as `markdown` with reviewed drafts sitting there, the overview said ready, the button went live, and pressing it produced the refusal. The two readers now ask one predicate, and an arm holds their answers against each other so a third reader cannot drift from either. **The no-draft row changes its wording too, and that is the half worth reading:** it used to say "no draft yet", which is true and points at the wrong thing — an operator follows it, writes a draft, has it reviewed, watches the button arm, and lands in the refusal. It now names the source, which is the part they can actually act on. The argument for this was already written down beside the refusal; it had simply never reached the second reader.

## [0.36.1] - 2026-09-17

### Added

- **Both consent stubs can fold several documents into one control with one sentence.** An entry may carry a `documents` list; the entry's own `wording` is then the sentence that names them all — *"I have read and taken note of the Imprint and the Cookie Policy."* — and each member's title inside it becomes that member's link. Four stacked "I have read X" lines read worse than one sentence, and for texts a reader merely takes note of, the agreement is the same either way. ⚠️ **What may be folded is the caller's decision, not the template's:** agreeing is a different act from taking note, and a confirmation that has to stand as its own proof stops being one inside a sentence about four other documents. The stub renders the group it is handed. **The sentence is never rewritten** — the runs come out of the wording by offset and reassemble byte for byte, because that text is what the ledger records as the thing agreed to, and an arm holds that over every shape. A member the sentence does not name keeps its own link beside it, announced with the control, which is the fallback a single document has always had. **An entry with no `documents` key renders exactly as before.** **Both trees carry it**, and the arms run over both from one dataset — a capability in one and not the other is exactly the drift a pair of shipped stubs invites.

- **Both consent stubs take an `aria-describedby` from the host and mix it into their own.** A validation message can belong to the *form* rather than to any one box — a re-consent screen locks the account, so somebody using a screen reader has to hear on submit why nothing happened, and every control there points at one shared line. ⚠️ **A host could not simply write its own attribute beside ours:** two `aria-describedby` on one element are not two descriptions, the browser keeps the first and drops the rest, so the host's would have silently taken the document link away. It is now appended to the ids the template already assembles, after the field's own — why this field is flagged, then what it points at, then whatever the screen wants said about all of them. A blank one is dropped rather than pointed at nothing, and a host that passes none sees no change at all.

- **The editor's objection-window release carries the legal classification, not just the schedule.** `ReleaseOptions` describes itself as the operator's legal classification of one change and carries seven fields; the editor built five of them. The two it left out — `changeClass` and `regime` — are exactly the ones that are classification rather than scheduling, and the publisher has read both all along. So a release from this screen froze a contract change with no regime and no class, and nothing said so: the publish succeeded and the columns were simply null. ⚠️ **It was quietest where it costs most.** A deemed-consent change binds people by their silence, and the classification is what that binding is later argued from. The regime is offered as a list read from the publisher itself, because it refuses one it does not know and a second list written on the screen would drift into a refusal on a release somebody had already scheduled. The class stays free text, as the command line's is. **An unsaid classification stays unsaid** — the controls submit an empty string and it is passed on as null, because "classified nothing" is allowed and "named a regime that does not exist" is refused.

- **An arm over every Alpine expression this package ships, held against Alpine's own CSP build.** The defect above shipped because there was no check over this surface at all — and it was found by a consumer's integration gate, over a view mounted out of `vendor/`, which is a surface an application-side audit does not open by default. `@alpinejs/csp` is now a dev dependency and the suite fails on an expression the CSP grammar refuses, on a component name nothing registers, or on a manifest that has dropped the oracle — that last one because a check whose oracle is missing skips, and a permanent skip reads exactly like a pass.

### Fixed

- **The wording dialog from 0.36.0 could never run under a Content-Security-Policy without `unsafe-eval`.** Alpine's CSP build parses the expressions in your attributes with its own grammar instead of handing them to `eval`, and that grammar refuses arrow functions, optional chaining and more than one statement in an attribute. The dialog carried a `fetch(…).then(…).catch(…)` chain written inline, which is all three at once — so on such an installation it opened onto nothing. ⚠️ **The silent half is the worse one:** `aria-haspopup="dialog"` is bound by Alpine, so Alpine *was* running, the promise of a dialog *was* announced to a screen reader, and the click then did nothing. The logic now lives in a published Alpine component, and the template is reduced to two calls — a form that parses under both builds, so one template serves either policy. **The anchor is unchanged and still carries the document's real address**, which is what makes the text reachable without script at all.

  **Upgrade:** if you have `ui.wording_dialog` on, publish the component and load it once — `php artisan vendor:publish --tag=legal-consent-assets`, then `<script src="{{ asset('vendor/legal-consent/legal-consent.js') }}" defer></script>` before Alpine. It registers itself on `alpine:init` and needs no bundler. **Without it the dialog does not open**, which is the one thing that changes for an installation that had it working; everything else, including the link, is exactly as it was.

## [0.36.0] - 2026-09-17

### Added

- **A document's text can open in a dialog over the consent form, instead of taking the reader off it.** The name inside the consent sentence has been the link since 0.24.0, and following it left a half-filled registration form — so the one place that asks somebody to read was the place that punished it. Set `ui.wording_dialog` **together with `routes.fragment`** and the WireKit consent checkboxes open the published text in a dialog instead — fetched from the fragment route on first open, which is what that route was built for. ⚠️ **The anchor keeps its real address, and that is not a detail:** a consent binds only where the full text was reachable *before* agreeing (§ 305 Abs. 2 BGB), and a dialog opened by script is not reachable without script — so the dialog sits on top of a link that works without it, never in its place and never behind a `#`. The promise of a dialog is announced only where scripting is actually running, because it is bound rather than written into the markup. **It takes two switches on purpose:** without the fragment route there is no address to fetch from, so there is no dialog and the anchor is exactly what it was. The text is not in the page until somebody asks for it — a form can name four documents, a privacy notice is tens of kilobytes, and in the normal case a reader opens none of them. A fetch that fails says so rather than opening onto an empty box, and points back at the link, because a dialog showing nothing reads as a document with no content to somebody who is then asked to tick that they read it. **The plain stub is unchanged**: it names no framework and needs no JavaScript, and it is not going to start.

- **`standingsFor()` reads the ledger once for a whole page of subjects.** A list showing ten people asked `standingFor()` ten times, against a table that grows with every re-acceptance — so a consuming application wrote its own batch query instead, and the part that went wrong was not the query. The fold that turns ledger rows into a holding is withdrawal- and objection-aware, and the first copy of it built its own list of four actions, missed two accepting ones (the deemed acceptance and the confirmed double opt-in) and counted an objection as an ending: three wrong answers about whether somebody consented. ⚠️ **Both readers share one fold**, and an arm holds their answers against each other subject by subject over ledgers of every shape, so a second implementation cannot drift from the first without turning it red. The map is keyed by subject **type and** key rather than by the key alone, because a `User` and a `Team` can both be number 1 and one of them would otherwise be handed the other's record. Every subject you pass in gets an entry, including one the ledger has never seen, so the map can be read without checking for absence — one query per subject type, whatever the length of the page.

- **A registration line that names several legal texts can now cover a binding one, and its sentence is what the proof freezes.** `accept()` takes the sentence the subject actually read, and the registration recorder hands it the `registration_wording` the operator configured. Until now a consent-bearing document's proof froze that document's **own** published label — the one this package's control renders — so folding a privacy policy into a line naming four texts made the screen say one thing and the proof another, on the record whose entire job is to demonstrate what the person agreed to (Art. 7(1)). The document's identity is untouched either way: `content_hash` and `document_version` name the text, this names the sentence beside it. ⚠️ **The two doors stay separate, and that is not a detail:** `accept()` still refuses a page that binds nobody and `acknowledge()` still refuses one that binds somebody, so a supplied sentence cannot route an informational page around the act built for it — an arm holds each direction. Configure nothing and nothing moves: without a `registration_wording` the proof freezes the document's own label exactly as before.

- **`registration_wording` answers in the reader's language instead of the one the config cache was built in.** A configuration cannot be translated per reader and this sentence is read by one, so a registry shipping seven languages had a German registrant tick a German sentence while the ledger stored the English one — a proof of a text they never saw. The configured value now goes through the translator, and because `__()` hands back its own argument when nothing is registered under it, **every existing registry is untouched**: a plain sentence stays a plain sentence, while a dotted key or a JSON-translated sentence resolves. A translation that resolves to nothing falls back to the literal rather than writing the empty sentence this resolver already refuses.

- **Both admin screens can be mounted inside a frame that already has a page title: `:heading="false"`.** They brought their own, and nothing could take it away — so an application that puts them in its own admin layout showed two page titles on one screen, which is what a browser sweep allowing one `h1` per screen rejects, and the only way out was a published copy of the view. It is the same switch the consent panel of this package has carried since it met the same frame. ⚠️ **The landmark keeps its name, and that is the half worth stating:** both sections name themselves with `aria-labelledby` pointing at that very heading, so dropping the heading and leaving the reference behind would point it at an id no longer in the document — a screen reader's landmark list would gain an unnamed region where it had a named one, which is not an improvement on a duplicated title. With the heading off, the section takes the same words directly. On by default, so nothing moves for an application that mounts either screen on a bare route.

- **The admin screens name documents and languages the way people read them, not the way the database stores them.** The status messages of these screens have gone through the `NamesLegalTexts` binding since 0.33.0 and the screens themselves had not, which is the half an operator actually looks at: the overview's row header read `terms` where the public page says "Nutzungsbedingungen", and the editor's translate button read *Translate from de* on a German screen — a translated sentence with one untranslated word inside it, which reads as a broken translation rather than as a language code. The row header, the per-row release control, each cell's accessible name and the editor's source language all go through the binding now. ⚠️ **The column header keeps its code on purpose:** seven language names side by side are wider than any screen, and this matrix is already the widest thing the package ships — the resolution belongs where a reader can reach it, which is the cell's own name. Nothing changes for an application that has bound nothing: the shipped implementation answers a language with its own code, because nothing here knows that `fr` is called French, and a document with its published title. **Resolved once per document and once per language and handed to the view**, so the screen's guarded query budget grows with the number of documents and never with the number of languages — there is now an arm for each half of that sentence.

- **The admin overview can reach the editor: set `admin.editor_route` and every cell becomes a link to that text.** The matrix showed, per document and language, the one state an operator reads before acting, and no cell led anywhere — you got from the overview to a text by typing its address. The package still ships no admin routes, because which application shows a release button and at what address is the application's decision; this is the seam that was missing for it, and it stays opt-in. **The parameters are filled by position, document first and locale second**, so `{document}/{locale}` and `{key}/{lang}` both work — a naming contract would refuse a correct route for a reason no operator could see. ⚠️ **The accessible name repeats the states the badges show**, because an `aria-label` replaces the content it sits on: a link announcing only "Edit Terms (German)" would hide the one fact the cell exists to state. The link carries no underline at rest, since an underline drawn across a row of badges runs through each pill and reads as struck out; a resting border is CSS this package does not ship, so publish the view if your design wants one. **A name that is not registered, or a route these two cannot fill, leaves the cells unlinked instead of turning a read-only screen into an error page** — and because that looks exactly like an installation which never set the key, `legal-consent:doctor` now says so.

- **`latest` and `ended` say what a standing could not.** An ended holding reads as `held = 0` with no version and no date, which states that nothing is held and nothing at all about *what* ended it or *when* — so a status line could not say "terminated on 3 September", and a ledger in which nothing was ever held, an objection on its own, had nothing to say beyond "not held". Both are returned by `standingFor()` and by the new many-subject reader, under the same folding rules, with the action as its stored value and the moment as the same normalized string `at` already uses. ⚠️ **An action that ends nothing does not overwrite one that did:** an objection rebuts a change deemed accepted by silence, not the agreement itself, so it moves `latest` and leaves `ended` exactly where it was — otherwise a screen would tell somebody their contract ended by an act that cannot end one. A holding that is live again has `ended` back at null.

### Fixed

- **The editor fits a phone: its actions wrap, its empty live regions cost nothing, and the result of an action appears beside the action.** Three reports about one screen, all three measured at 390 px before anything was touched. **The actions** sat in a `button.group`, which holds its children on one line at every width — right for a segmented control, wrong for three separate acts: the widest ended **158 px past the viewport** with German labels. They are a wrapping row now, in WireKit's own vocabulary rather than a class of this package's invention. **The two live regions** are always in the DOM, which is what makes an update announceable at all — but empty they were still children of the stack and took a gap each, putting a band of **162 px of nothing** between the heading and the field. They are visually hidden while empty and ordinary children the moment they have something to say, which is the pattern the consent panel has carried since the same measurement was taken there. ⚠️ **And the status region moved to where its buttons are:** it sat above the field, so pressing Save put the answer above a field whose button is below it — on a phone, off screen at the moment somebody is looking for it. **The preview is set as prose**, through the card body, because a preview that does not look like its subject invites somebody to correct spacing that was never wrong.

- **On a phone, the release control is where a reader can see it.** As the last column of a grid that is documents by locales, the only control this screen has sat past the right edge of the visible table — measured at 390 px: 200 px beyond it, reachable solely by scrolling the table sideways, with the reasons a blocked release gives sitting out there beside it. It is its own row now, across all columns, held at the left edge of the scroller so it stays in view however far the grid is scrolled. The desktop widths are unchanged, which is the control the repair had to pass, and removing the release column is also what shrank the grid — at seven locales it now overflows its scroller by 35 px instead of 530. ⚠️ **An earlier report against a row here was about HEIGHT and it was right at the time:** a blocked row listing one full sentence per language was 210 px tall, and a row under each document would have made a six-document grid worse. Grouping the locales under the reason they share settled that — the same change now costs **nine** pixels (129 against 120 at 1728 px), and the arm that guards it carries both numbers so the next drift reads as drift.

- **The editor no longer tells you the source changed *after this translation was reviewed* about a translation nobody ever reviewed.** `save()` does not stamp the source hash — only a review and an applied machine translation do — so a translation somebody typed by hand and never signed off carries no stamp and counts as stale. That judgment is right: nobody has confirmed it against today's source, and the publish gate should hold. The sentence was not, because it narrated a sequence of events that did not happen, on the screen where a person decides whether a legal text may go out. There are two sentences now, one per reason, and the component picks which — a view branching on the boolean itself is how two stubs come to say different things about one draft. ⚠️ **The original sentence is kept for the case it was written for** and says something the new one cannot: a human *did* sign this off, and then the text they signed against moved. Trading one wrong sentence for another would have been no repair. In the WireKit view the hint now carries the warning intent, because as ordinary body copy between the description and the field it read as part of the description — still a plain text rather than an alert, since the container around it is already a live region and nesting two double-announces.

- **A subject whose primary key has no lossless string form is no longer shown other people's consent records as its own.** The ledger's `subject_id` is nullable and the writer stores null for such a subject, so asking the standing for one asked for rows where that column *is* null — which is not their ledger, it is every id-less row of their own type, merged. Two such subjects shared one answer and neither answer was theirs. It reads as an empty standing now, which is the honest answer when the ledger holds nothing that names them, and it is also the only answer the many-subject reader can give — a subject with no key has nothing to file an entry under, and two readers of one ledger that cannot agree are worse than either result. **The direction is the safe one:** somebody is asked to accept again rather than recorded as having accepted something they never saw.

- **The text editor can discard a draft, through the one writer that is allowed to.** `LegalDraftWriter::discard()` exists precisely so an application does not delete the row itself — it refuses the source locale, fires `LegalDraftDiscarded` for a listener to record, and is the only writer of that table. The screen did not offer it, so anybody who wanted the door built the action beside it, which is how a second writer of a one-writer table appears. The case that needs it is a machine translation nobody wants: it holds a language in a state that is neither published nor gone, and for an informational page it holds that language out of release entirely, because only locales with a publishable draft are released. **The control appears only where it can do something** — a translation that has a draft — and the WireKit view puts it behind a real confirmation rather than the browser's own, which renders outside any design system. ⚠️ **The component clears its own text afterwards**, through the same path a translation takes, so the editor does not go on showing a draft that no longer exists and the next save cannot write those bytes back. The two refusals answer in the package's words on the screen and keep the developer-facing ones for whoever reads a stack trace.

- **The text editor says whether a draft has been signed off, and stops offering the stamp once it has.** The state reached both views and was rendered in neither, so a reviewed draft looked exactly like an unreviewed one the moment the status line was replaced by the next action — on the one screen whose entire product is that a human approved these exact bytes. It is now stated beside the heading with a label in front of it, because a colored chip reading *Reviewed* is not self-explanatory and its color carries nothing for a reader who cannot see it. ⚠️ **And the button no longer offers an act that would change nothing:** pressed on an already-reviewed draft it reported success and did nothing, which is what teaches a reader that a button means nothing — expensive on the one the publish gate depends on. It comes back on its own, because every write to a draft's body resets the state, so a reviewer who fixes a typo gets the stamp back with the work it applies to. Both views, and a locale with no draft at all says nothing rather than claiming a state for a text that does not exist.

- **The set of documents this package ships is pinned, so one can no longer arrive without being announced.** An entry in the `documents` default is not a setting: it is a statement about which legal texts an application carries, and it is seeded, published, versioned and consented to. A release that adds one makes that statement on every consumer who has not published their own block, which is the ordinary state of a fresh installation — and a consumer met exactly that as a seventh row appearing in their admin overview, with nothing anywhere saying it had arrived. A guard now holds the shipped keys and each one's `legal_basis`, so adding or changing either is a red test whose repair is two steps: adjust the list **and** write the entry. ⚠️ **Nothing about the current set changed, and the record is worth stating because the report assumed otherwise:** `terms`, `privacy` and `newsletter` have been in the shipped default since the commit that predates `v0.1.0`, and `imprint` was a rename of an existing example rather than an addition. There was no unannounced arrival to correct — what was missing is the thing that would catch the next one.

- **A registry written as a list no longer reaches the admin screens as documents named `0` and `1`.** `documents` has one reader that filters it — a key that is an integer with no definition behind it is a position in a list, not a document — and five places counted it themselves instead. So `'documents' => ['terms', 'privacy']` was skipped by every command and shown by both admin screens, as two entries with no configuration behind them. The admin overview, the editor, `legal-consent:check-drift`, `legal-consent:cache-flush` and the document-fragment route all go through the same reader now, and an arm holds them to the same answer over the same configuration — the manager and the editor had drifted into the *same wrong line, word for word*, which is what happens when nothing is watching whether two readers agree. ⚠️ **A document whose key merely looks like a number is untouched.** `'2024' => [...]` has a definition, so it is a document and stays one; only the positions of a list are dropped.

- **`legal-consent:doctor` says which half of its report it could not check, instead of ending on a connection error.** Four of its sections are read from the database — the published documents, the tamper-evidence chain, the document cache and the `database` notification channel — and until now an unreachable one ended the command. A consumer had it in the statics stage of their gate, which boots the application and deliberately reaches no external service because nothing in that chain had ever needed one; after upgrading, a configuration check was a red lane with `Connection refused` in it, and in the next repository to adopt that arm the same failure would have read as a package defect. It now names the half it could not look at and why, and carries on with the configuration comparison, which needs no connection at all. **The exit code stays where it was:** a key that does not reach your runtime is still a failure, and a database nobody could reach is not — and it does not hide the first behind the second. ⚠️ **A database that is there but not migrated is untouched by this.** Every one of those readers already answers for a half-finished installation on its own, which is the state a doctor earns its name on; only a refused *connection* is reported as unchecked.

## [0.35.0] - 2026-09-17

### Added

- **`translation.connection` and `translation.queue_name` put the machine translation on a lane of your choosing.** Both default to null, which is exactly where it went before: your default connection and its default queue. That is the wrong place for it, and the numbers say so rather than the preference — a starter kit whose Horizon configuration ships from a template gives a worker 60 seconds and retries after 90, against a job this package documents as taking minutes. Raising that supervisor's timeout is not the answer either, because it would then apply to every job your application runs and `retry_after` would have to move with it. Point these two keys at a connection sized for a language model and the rest of your queue is unaffected. An empty string counts as unset, so an env-backed key that exists and is blank still means *the default* rather than a lane named nothing.

- **A page you show inside a checkout can be written to the ledger without pretending to be part of your sign-up form.** `acknowledge()` has been callable from anywhere since 0.34.0, but the flag unlocking it was `acknowledge_at_registration` — one key standing for two different facts, so a confirmation shown before every purchase could only be recorded by configuring something untrue about where it appears. `acknowledgeable` now carries that permission on its own, with `acknowledgment_wording` as its sentence, and the registration flow leaves such a page alone. **Nothing in an existing registry changes:** `acknowledge_at_registration` still means what it says and still implies the general permission, and `registration_wording` still wins where both wordings are set, because it is the more specific of the two. Both keys or neither, exactly as before — a flag without a sentence is a configuration that does nothing, which you find, rather than a write that fails, which your users do.

- **`ConsentMethod::TransactionGate` names a confirmation shown inside a purchase.** The existing cases would each have said something false about it: `RegistrationCheckbox` asserts a sign-up form that was not involved, `ReConsentGate` an acceptance after a document changed that never happened, and `FirstUseGate` names the moment *after signing up, before first use* — while this one is shown before **every** purchase, to people who have used your application for months. The ledger is append-only, so a row filed under any of them could not be corrected afterwards; under an Art. 15 request it would describe a screen the person never saw.

- **Where the business object goes, for a record that belongs to one.** A confirmation shown in a checkout is about a specific purchase, and the answer was already there rather than missing: `ConsentContext` takes a `requestId`, the column behind it holds 64 characters, and it is one of the fields folded into the tamper-evidence hash. Pass your order reference there and it is covered by the same proof as the version and the wording — one row, one chain, no second system to reconcile against. Documented now because the obvious place to look is `source`, which holds 32 characters and is about the channel a consent arrived through, not what it relates to.

### Changed

- **The comments in the shipped source no longer open with a warning sign.** A distributed package hands its comments verbatim to every consumer, and a decorated one says nothing a plain one does not — the sibling packages of this fleet already refuse them, and this one had collected 133 across 66 files. Nothing a comment says has changed: each of those lines opens with an emphatic clause that carried the meaning by itself, and that clause stays. A guard keeps them out from here on; a status glyph inside something the package *prints* is untouched, because that is what a reader sees on their screen rather than decoration in a file.

### Fixed

- **A translation that ends badly now says so, instead of leaving the editor claiming for an hour that it is still running.** The marker a queued translation reports itself through was cleared in a `finally` — which does not run in the case the job exists for. A worker killed at its timeout ends inside a `SIGALRM` handler that calls `exit()`, so nothing in the job's own body runs to its end, and the marker stood for its full time-to-live while the screen polled every few seconds over a worker that had died in the first minute. The same path covers `queue:restart` during a job and an out-of-memory kill. The job now answers through `failed()`, which is the one route a hard kill still takes. **And the marker can now carry a sentence rather than only a state:** an empty marker can say *not running* and nothing else, so the three refusals the queued path used to swallow — no translator bound, a document too large, an unparsable one — travel their own message to the screen, exactly as the inline path has always shown them. An unexpected defect sends none: its message belongs to whoever reads your failed jobs, not to the person waiting on a text. The sentence is read once and removed, so a failure already spoken is not announced again on the next render. **Every finished run now ends in a sentence**, including the two that used to end in silence: a translator that answered with the text already on screen, and a marker that reached its time-to-live without a draft ever arriving. Silence there reads as a run still underway, which is the hour this whole mechanism exists to stop — and the editor is still only rebuilt when the text actually differs, because rebuilding it to re-seed the same bytes throws away a cursor to change nothing.

- **After a translation the editor shows the translation, instead of the old text over a form field that already carries the new one.** The rich editor sits behind `wire:ignore` — WireKit's documented integration, and what keeps a mounted editor alive across a Livewire morph — which also held a server-side replacement out of it. So Translate left the visible editor on the previous text while the hidden field carried the translation, and that is worse than a stale screen: the engine writes its own document back on the next keystroke, so editing what you see and pressing Save stores the old text over the translation, with nothing failing anywhere. Measured by a consumer against 0.34.0 in Chromium. The ignored subtree is now keyed on a nonce the server bumps whenever it replaces the body, so a replacement rebuilds the editor and ordinary typing does not — a key derived from the text itself would also rebuild on every save, throwing away the cursor and the reading position in a document of tens of kilobytes. **The queued translation path carried the same loss one level deeper**, and on the route this package recommends for a real translator: a dispatched job is invisible to the page that dispatched it, so after the worker finished, the old text was still what the SERVER held, polling stopped, and the page never showed the result at all. It now takes the draft the worker wrote once the run is over, and announces it — and announces nothing when the run left the draft exactly as it was, because a job that gave up clears the same marker and a machine translation is not something to report twice.

- **`legal-consent:doctor` no longer reports a key your published file omits while the merge is still delivering it.** Since 0.34.0 the shipped config is merged UNDER a published one recursively, precisely so that a key added inside a block you already published still arrives — and this command went on diffing the two files, reporting every key yours did not name, in red, with that list driving its own exit code. It was measured by a consumer whose integration branch had gone red over exactly that: a published file missing keys the recursive merge had been delivering the whole time. The report now asks the **runtime**, which needs no knowledge of how the merge works and stays right if that ever changes. What it still catches is the one state no comparison of two files can see: a **stale config cache**, built before the package added the key — a cached configuration skips the merge and serves what it captured, so the default cannot arrive until the cache is rebuilt, and that is a deployment state rather than a file state. The closing advice moves with it, and that half mattered more than the red lane: *copy the missing keys into the matching block* writes package defaults into your file and freezes them on the day the package improves them, which is exactly what the recursive merge exists to prevent. It now sends you to `config:clear` first, and to an edit only where the key stays missing. The `documents` registry is left out of this report altogether, for the same reason it is no longer merged into — a document you do not serve is your decision, so naming it would be a true sentence carrying a false finding.

- **The release button in the manager and the editor refuses a document whose text does not come from the draft store, instead of freezing a text nobody reviewed.** The two halves of a release read different texts: readiness is judged over the DRAFTS, and the publisher reads whatever source the document is configured for. On `drafts` those are the same bytes. On `markdown` they are not — so a draft written and marked reviewed on screen passed the check, and the FILE was frozen as the evidence of what was in force, while the screen reported the release as done. The frozen text is exactly what a reader sees afterwards, which is why this is worse than a wrong button: nothing failed anywhere, and the only way to notice was to read the row. Such a release is now refused with its own blocking reason, `NotDraftBacked`, in all seven shipped languages, and the refusal is raised **before** the draft check so it names the source rather than a missing draft — a reader told "no draft has been written" writes one, reviews it, releases again, and lands straight back in the case this prevents. **Nothing you could do before is gone**: `legal-consent:publish` goes through the publisher directly, which is the route a markdown-sourced document has always taken, and a document on `drafts` releases exactly as it did.

- **A field added to a shipped document now reaches a host who published that document.** The companion to the registry fix above: the host owns the key SET — a document they did not name stays unnamed — while the merge still descends into each document they did name. Without the second half, a `retention` window or a new `source` added to `terms` in a later release would stop reaching exactly the hosts who customized their registry, which is the failure the recursive merge exists to end, one level down.

- **The `documents` registry is no longer merged into, so a document you removed stays removed.** Since 0.34.0 the shipped config has been merged UNDER a published one recursively, which was the right repair for a real problem: with Laravel's flat merge, a key this package adds inside a block you already published never reaches you, and a corrected default silently never takes effect. `documents` is the one block where that reasoning does not hold, and this package had said so itself before the change: it is a registry of what your application serves, not a set of knobs with defaults, and the entries shipped in it are examples the config file labels as such. Recursing into it put a document back that a host had deleted on purpose — measured in an application whose `newsletter` block had been commented out since the beginning, which found a seventh row in its admin overview after the bump. That entry carries `legal_basis: consent`, so it is not cosmetic: it appears in every surface that enumerates the registry and can gate sign-in the moment it is published, and it would have reached **every** host that does not serve one of the shipped examples. Nothing turns red when it happens. **If you never published a `documents` block you are unaffected** — the shipped registry still reaches you whole, which is the case a new installation is in. If you published one, it is now yours exactly as you wrote it, which is what it was before 0.34.0. Every other block keeps merging deeply.

- **An Art. 17 erasure and the retention sweep record afresh, so a lawful rewrite does not read as tampering.** Both re-link the rows they touch, which changes what each row hashes to, and the audit would otherwise have reported the result as a replacement — permanently, on a ledger that was corrected exactly as it should have been. This is the same reason those two operations repair the chain links in the first place.

### Security

- **The newest row of a tamper-evidence chain is now witnessed too, so it can no longer be replaced without the audit saying so.** A row was vouched for by the link its *successor* stores — which leaves exactly one row per person uncovered, and it is the worst one to leave uncovered: the newest row is the one that says what somebody currently holds right now. Truncating it showed up as a gap; rewriting it did not, and `legal-consent:verify-ledger` reported the ledger as intact. Each row's own hash is now recorded beside it, in a table of its own, and the audit checks the tail of every chain against it. Nothing about the existing chain changes and no stored value moves: what is recorded is exactly the link a successor would carry, so for every row that has one, that same string is already in the next row. It is worth what the chain is worth — with `tamper_evidence_key` set, an actor with table-write access cannot produce the value for a row they substituted; without a key they can, exactly as they can already re-chain the ledger, and the command's closing note now says which of the two you are running. **Existing ledgers are unaffected on upgrade:** rows already written were never witnessed, so no evidence exists to judge them by and they are treated as history — the check applies from the migration onwards, and the boundary between the two is recorded with a proof of its own so it cannot be moved. A **tail truncation is still not detectable** and the note still says so; a deleted row and a row your retention sweep removed look alike, and closing that needs an anchor outside this database.

- **A direct `INSERT` into `legal_consents` that carries a valid chain link is now reported.** The audit already caught a row written with no link at all, and a fabricated chain under a fresh token — but a row inserted straight into the table, linked correctly onto an existing chain and reusing that person's own token, passed every check, because nothing was required to have been written by this package. It is now, from the migration onwards.

## [0.34.0] - 2026-09-16

### Added

- **The editor's machine translation can leave the request.** `translation.queue` dispatches a job instead of waiting, and the editor polls until the draft appears. Off by default, because off is the behavior that needs no infrastructure — an application without a queue worker keeps working exactly as before. Turn it on if your translator is a language model: a privacy notice is around 15 kB of text, which is an ordinary length for one and a long time for a model, and a consumer measured the inline call ending in a 500 twice in one day. The duration is not this package's to guess — `LegalTextTranslator` is your binding and might answer in microseconds or in minutes — so the answer is a request that does not wait rather than a timeout chosen here, which would be wrong in both directions. Nothing else moves: the job produces the same unreviewed machine draft, the human review gate is untouched, and a translator that cannot answer writes no draft at all instead of leaving half a translation behind.

- **A new opt-in route returns one published document as a FRAGMENT, so a dialog on your registration form can hold the text a consent checkbox names.** Following that link today navigates away from a half-filled form, which punishes the one thing the form wants somebody to do: read before agreeing. `routes.fragment` registers `GET {prefix}/document/{key}/{locale}`, returning the published text with no layout and no stylesheet — publish the stub (`legal-consent-views`) and wrap it in whatever your own reader uses. The body stays out of the page until somebody asks for it: a form can show four documents, a privacy notice is tens of kilobytes, and in the normal case the reader opens none of them. It serves **published** documents only, under a registered key and a configured locale; anything else is a 404, a draft included. It is the one route here whose default stack carries no `auth`, deliberately — somebody reading a registration form has not signed up yet, and a login wall in front of the terms they are being asked to accept is the failure this removes. It adds no exposure: the text is the one you already publish at the address the checkbox links to, in a different shape. **Off by default, and the fallback is not a consolation prize** — with it off the anchor keeps opening your own page, which is the half that carries the clickwrap, because a consent binds only where the full text was reachable *before* agreeing (§ 305 Abs. 2 BGB) and a dialog opened by script is not reachable without script. The dialog belongs over that link, never in its place. A WireKit-styled twin ships alongside the plain stub (`legal-consent-wirekit`), and it is worth publishing: a legal text is the longest prose this package renders, and `prose` carries the readable-measure clamp — without one, a privacy notice read at 140 characters per line is a text somebody stops reading, on the one screen whose whole argument is that they should read it.

- **The documentation now states which tags the sanitizer keeps but the rich editor cannot create — and a guard pins it.** The toolbar has always offered only formatting the sanitizer keeps, so nothing an admin types can vanish on the way to storage. That guarantee runs **one way**, and the other way cost a consumer a table in production: the sanitizer also keeps tables, headings, `blockquote`, `pre`/`code`, `sub`, `sup`, `abbr` and `mark`, because a legal text also arrives from a seeder, an import or `legal-consent:publish`. The rich editor's engine is your application's dependency, not this package's, and a Tiptap factory built on `StarterKit` alone does not know a table node — so it drops it while *parsing*, before anybody touches the screen, and the next save stores the loss without an error anywhere. The managing-legal-texts guide now says so and names the way out; two arms hold both halves, so a table button appearing in the toolbar is a red test rather than a silent new requirement on your editor factory.

- **`LegalDraftSet::releaseLocales()` answers which languages a release of one document covers, so your own screens can ask the same question this package asks.** 0.33.0 narrowed that list for an informational page — those bind nobody, so one missing translation should not keep an imprint off your site — but the answer lived in a private method of the admin grid. It reached the release button and nothing else. Pass the locales you configured and get back the ones a release actually covers; the document's type is resolved from its own key, so no two callers can answer it differently.

- **`legal-consent:doctor` reports a configured notification channel that cannot deliver.** With `database` in `notifications.channels` and no `notifications` table, every database notification job for a legal-text change fails and the only trace is a queue worker log. The doctor now names the channel and both ways out. Only that channel is checkable: whether a mailer reaches its host cannot be answered without sending something, and the command says so rather than implying a check it does not perform. It is a warning, not a failure — one migration fixes it. Note that the mail of the same notice is unaffected, because Laravel queues one job per channel; what a missing table costs you is the in-app record.

- **An informational page your registration form actually shows can now be written to the ledger, per page.** A single checkbox naming a privacy policy, an imprint, a cookie notice and an accessibility statement together is an ordinary registration form — and until now the ledger recorded the privacy policy and skipped the rest, because an informational page binds nobody and the recorder rightly refused to claim otherwise. Set `acknowledge_at_registration => true` on such a document, together with the `registration_wording` your form puts next to it, and each one gets its own `Acknowledged` row carrying the version and the content hash the person saw. Both keys or neither: a document flagged without a sentence is simply not covered, because there is nothing truthful to write without one, and a configuration that does nothing is better found by you than a registration that fails is found by your users. The wording is required rather than invented for the same reason — this page carries no acceptance sentence of its own, since the package never asks the reader for anything on it, so the only honest sentence is the one you showed. Nothing is flagged by default and nothing changes until you flag something.

- **`ConsentManager::acknowledge()` writes that row from anywhere, and refuses everything else.** A consent-bearing document is sent to `accept()`, which guards the acceptance sentence this package rendered; an informational page you have not flagged stays refused, because a page that binds nobody does not collect ledger rows on request. `statusFor()` and `hasAcceptedCurrentLegalMany()` answer for a flagged page, so you can see which version somebody acknowledged and whether a newer one has been published since. **It is never a gate.** Such a page is never reported as outstanding and a new major of it blocks nobody: you get the state and a way to write it, and whether that becomes a banner, a hint or nothing at all is your decision. The source-locale fallback is untouched, which is why these pages stay `informational` instead of becoming `acknowledgement` — an imprint published only in your source language stays reachable under every other locale's URL.

- **`LegalDraftWriter::discard()` takes a draft away, and fires `LegalDraftDiscarded` so you can record that it happened.** The writer could save, translate, review and version a draft; there was no way to remove one. A machine translation nobody wants is the case that needs it — it holds a language in a state that is neither published nor gone, and for an informational page it holds that language out of release entirely, because only locales with a publishable draft are released. Without a door here the only way out was deleting the row yourself, which puts a second writer on the one table this class exists to be the only writer of. The event carries the draft as it last was, with no row behind it any more, so a listener can say what was discarded without a query that would find nothing; the actor is the opaque string you pass, unstored, exactly as with `LegalDraftSaved`.

- **The source locale cannot be discarded, and says so rather than reporting the draft missing.** `LegalSourceDraftCannotBeDiscarded` is thrown before the draft is even looked up. Every translation measures its freshness against the source's hash and falls back to the source when it has none of its own, so removing the source would leave every other locale of that key measured against a text that is not there. Asking first means you get the structural answer even when no source draft exists yet, instead of a not-found that sends you looking for a row. Nothing about the ledger changes either way: discarding touches a draft, never a published version.

### Fixed

- **A blocked row in the legal-text manager is a third of the height it was.** The release column listed one full sentence per language, so with seven locales configured a blocked row stood 210 px tall and six documents made a grid showing two rows per screen. The locales are now grouped under the reason they share — "not reviewed: de, en" instead of two lines — which brings the same row to 69-92 px. **No language disappears**: every one is still named beside its reason, because an operator needs to know which one to go and fix, and a refusal summarized to "seven languages are blocked" would be shorter and useless. ⚠️ This was reported as a WIDTH problem — the column "sitting outside the frame on the right" — and that does not reproduce: measured in a browser at 1728 px with seven locales all blocked, the cell is 486 px wide, nothing in it overflows, and the table's scroll width equals its width. The proposed fix, moving the column to a full row under the document, would have made the real problem worse. The height is now measured in a browser at three viewports, so it stays where it is.

- **The admin grid and the release button on the same screen no longer disagree about one document.** For an informational page with a language nobody had translated, the grid computed its blocking flags over every configured locale while the release button asked the narrowed list — so the row read "blocked" above a button that would have released it, and an operator had no way to tell which half was right. The editor's own release narrowed nothing at all, so the same page went through from the overview and was refused from the editor. All three now read one answer.

- **A published config no longer hides settings this package adds later.** `vendor:publish` writes every top-level block, and the framework's flat merge then treats each of those blocks as complete — so a key added inside one of them in a later release never reached a host who had published, and read as null with nothing logged. The provider now merges underneath a published file section by section. A list a host narrowed is left exactly as written, including an emptied one: an allowlist that quietly regained entries somebody removed would be a worse bug than the one this fixes.

## [0.33.0] - 2026-09-15

### Added

- **`LegalDocumentReleaser::nextVersionFor($key, NoticeMode $mode)` answers which version a change of that shape has to carry.** Since 0.32.0 the publisher refuses a gating mode on a version that keeps the active major — the right refusal, and on its own it leaves the operator with the question it raises, because the version still comes from the draft row and a person types it. A gating change answers the next major, anything that must not ask again answers the next minor of the active version, and a key nothing has published yet answers `1.0.0`. **It enforces nothing**: no release path calls it, and a project with its own numbering keeps it. What it removes is every consumer writing the same four lines.

### Changed

- **The admin screens name the document and hand the language to the application, instead of quoting the configuration key and the locale code.** An administrator read `terms (fr)` for a document the public site calls "Nutzungsbedingungen" in a language its own switcher offers as "Französisch" — and the reasons in those sentences have been translated since 0.22.0, which made the untranslated half louder rather than quieter. The document is now named by its published row's title, falling back to the shipped `legal-consent::titles.*` catalog and finally to the key, which stays the honest answer for a document nobody has named. A **language** is still answered as its code: nothing in this package knows that `fr` is called French, and the library that does lives in `ext-intl`, which this package does not require — making every consumer install an extension to read a status line is the wrong trade. `Pushery\LegalConsent\Contracts\NamesLegalTexts` is the seam for both halves, so an application with a language switcher supplies the names without rewriting the sentences.
- **The admin matrix asks for the published state once per document instead of once per cell.** `LegalDraftSet::unpublishedChanges(array $locales)` answers for a whole row in one statement; `hasUnpublishedChanges()` is unchanged, keeps its single-draft signature and now goes through the same predicate, so a cell and a row cannot answer differently. Six documents in seven languages cost 42 statements for something one statement answers — on a Livewire component that re-renders on every filter click. A consumer measured that and folded the matrix itself rather than use the shipped one.
- **An informational page is released in the languages that have text, instead of waiting for every configured one.** A release is atomic across locales so a subject is never bound in a language it did not read — which is the right rule for a contract, a privacy notice and a real opt-in, and no rule at all for an imprint, a cookie notice or an accessibility statement. Those bind nobody, and the read path already serves the source language under any other locale for exactly these rows. One missing translation nevertheless kept such a page off the site completely: the capability was there and the route to it was closed. Only a language with **no draft at all** is left out; one whose draft is written and unreviewed still blocks the release, because that is a reason an operator can act on, and when no language has a draft the refusal still names every one of them.

### Fixed

- **The number under a release counts the people of every language it covered, each of them once.** A consent row carries the language it was given in, so `affects()` answers per (key, locale) — and the admin manager reported the first released row's count under a release covering every configured locale. In a seven-locale installation that read "affects 0 people" while one person was a major behind on the German text, under the sentence an operator reads to decide whether the announcement needs a second look. `LegalDocumentReleaser::affectsRelease()` answers for a whole release instead: summing the rows would count a subject who accepted two languages twice, and somebody who holds the new major in any language is not behind on it, because the major belongs to the document rather than to its translations. `affects()` keeps its per-locale meaning, which is the unit the notice sweep works on.

## [0.32.0] - 2026-09-15

### Changed

- **A release that asks for re-consent without raising the major version is refused.** The gate asks whether a subject holds a document's major version, so an active re-consent published as a minor or a patch reached nobody who had accepted the major: the row said a re-consent was requested, and no earlier acceptor was ever asked for one. The publisher now refuses a gating mode on a version that keeps the active major, with a message naming the version to publish instead. A document's first publication is unaffected.

  **Upgrade:** publishing a minor or a patch with `NoticeMode::ActiveReconsent`, or through `publish(..., isMaterial: true)`, is now refused. Raise the major to ask for re-consent, or publish the minor in a mode that does not gate.

### Documentation

- **The document source contract says that `type` is the document key.** `LegalDocumentSource::resolve()` and `fingerprint()` receive, and `RawDocument::$type` carries, the name a document is registered under (`terms`, `privacy`), not a `DocumentType` value. Their docblocks said "type" and nothing more, which reads as the enum. Nothing a custom source implements or calls changes.

### Fixed

- **The legal text manager releases a privacy notice.** Its release button used an active re-consent for every document, which the publisher refuses for a privacy notice, so the button failed for every privacy notice and a consuming app had to fork the final component to release one. The manager now releases each document in the mode a material change of its type takes: an active re-consent for a contract or a real consent, info-only for a privacy notice, silent for an informational page.

## [0.31.0] - 2026-09-15

### Added

- **Every state word the admin matrix draws has a short form, in all seven languages.** The matrix carries one column per locale, so the widest state word decides the table's width — and the words are sentences: "Unpublished changes" is nineteen characters and its German version twenty-eight. Measured in a consuming application at 1728 pixels wide, the table wanted 1407 pixels of content space and had 1400, so it fits on no desktop width at all; letting the cells break inside a word makes it fit and stacks "Not written" one letter per line, in each of the seven columns. Each state now ships a short form beside its long one — `admin_not_written_short` and its five siblings — and the package's own matrix draws the short form in the cell, keeps the long one as the badge's accessible name, and explains all six once in a legend above the table. The short forms are drawn from each language's own wording rather than translated from English, so the legend explains a word from the same family. Nothing is removed: a host rendering the long form keeps it.

## [0.30.0] - 2026-09-14

### Changed

- **A refused lead time says which deadline it measured to.** The publisher checks two different spans under one rule: for a deemed-consent change the statutory period is the objection window, and for every other change that owes notice it runs to enforcement. The refusal called both of them enforcement, so an operator whose objection window was too short was told to move the enforcement date — which was never the problem — and was refused again with the same number. A reported case: announcement 2026-08-01, objection deadline 2026-09-01, enforcement 2026-11-01, and the message named 2026-11-01's change as enforcement at 2026-09-01. The exception now carries which span it measured, words it with a sentence of its own in all seven shipped languages, and names the end date under a placeholder that says what it is — `deadline` for the objection window, `enforce` unchanged for the other. A host carrying its own translation of the existing sentence keeps working: only the case that was wrong got a new key.

- **`statusFor()` says which language it answers about.** It resolves a mandatory document the same way registration does — the locale you asked for, then `fallback_locale`, then `default_locale` — and reports on whichever version it found, so a reader in a language nothing was published in gets a status for the documents they are actually shown. That has been the behavior since 0.26.2; what was missing was the sentence saying so, and an arm holding it to the checklist. The two used to disagree, and an application combining them to ask what an account still owed read the silence as "nothing owed". A voluntary consent is deliberately still strictly per locale: it may never be required, so not published here means not offered here.

## [0.29.0] - 2026-09-14

### Added

- **A lead time that is too short can be worded in your language.** `LeadTimeTooShortException` built one English sentence and kept nothing else, so a host could neither translate the refusal nor name the document by its title. It now carries `documentKey`, `minDays`, `announceAt` and `enforceAt`. `label()` names the translation key `legal-consent::ui.lead_time_too_short`, shipped in all seven languages, and `replacements()` fills its placeholders with the document's title, the minimum and both dates. The release screen states the refusal that way. The exception's message is unchanged.

### Fixed

- **The unstamped-boundary warning no longer sends a migrated installation to `migrate`.** `legal-consent:doctor` and `legal-consent:verify-ledger` both said to run the package migrations because 000024 stamps the chain-root boundary. It only does that when it runs with `tamper_evidence_key` already set. An installation migrated before the key was set gets its marker from the first consent recorded with the key, and running `migrate` again changes nothing, so the advice left the warning standing with nothing to act on. Both messages now name the two cases, and say that every row already in the ledger when the marker is stamped counts as history.

- **A deemed-consent change can follow a major that went out as an active re-consent.** An atomic release publishes every locale in one transaction, one after another, and the publisher's check that one major carries one notice mode across locales compared the first locale against siblings still holding the version being replaced. Any change of mode within a major was refused at its first locale, so in an installation with more than one locale no deemed-consent change could follow a major at all, from the editor or from `LegalDocumentReleaser`. The releaser now names the locales it publishes together and the check skips them: each is about to carry the incoming mode, and a failure at any of them rolls all of them back. The per-locale `legal-consent:publish` is still checked against every sibling.

- **The editor and the manager show a refused release instead of failing the request.** Both screens promise a status message for every failure, and both caught only the refusals that had their own exception type. Every other refusal from the publisher, among them a deemed-consent change without an objection deadline, a major released under silence and a version lower than the active one, left the Livewire action as a bare `RuntimeException`: a 500 on an admin screen, with the reason in the log only. Those refusals are now `LegalPublishRefused`, which still extends `RuntimeException`, and both screens print their message after “… was not released”. A database failure is not one of them and still surfaces as the error it is.

- **A frozen change item names its change set through a connection that stringifies fetched values.** `change_set_id` had no integer cast, unlike `position`, so under `PDO::ATTR_STRINGIFY_FETCHES` it arrived as a string. The refusal to edit a published item then named change set 0, and the refusal to delete one threw a `TypeError` from the exception factory instead of `LegalDocumentFrozenException`. The column is now cast like its sibling.

- **A subject whose morph alias is a number is notified and deemed like any other.** Laravel accepts a numeric morph alias such as `Relation::morphMap(['404' => User::class])`. The resolver behind both notice sweeps grouped the ledger by `subject_type`, PHP turned `'404'` into the integer key `404`, and every group that was not a string was skipped as unmapped. Nobody under such an alias was reached: `legal-consent:dispatch-notices` reported the audience, queued no notice and still stamped the version as notified, and `legal-consent:close-objection-windows` deemed nobody. The grouped key is read as the string the ledger holds. A version stamped while this was broken is not swept again by itself, because the sweep only takes versions whose `notified_at` is empty. An installation whose aliases are not numbers sees no change.

- **A document whose key looks like a number is part of the publish matrix.** A key such as `'2024'` is an integer once PHP holds it, and the matrix behind `legal-consent:publish --all`, the doctor's report of unpublished documents and `legal-consent:rerender` without arguments dropped every key that was not a string, to keep a config written as a list out. Such a document was never published by the bulk publish, never reported missing and never re-rendered, while registration, `legal-consent:check-drift` and `legal-consent:cache-flush` handled it. An integer key is now left out only when its value is not an array, which is what an entry of a list looks like.

### Security

- **`legal-consent:verify-ledger` no longer skips the root proof for a chain whose `subject_token` is empty.** The check that catches a consent planted as a new chain exempted an empty token alongside the unkeyed and un-migrated cases, so a single `INSERT` with `subject_token = ''` and the genesis link, for a subject who never consented, still verified as intact while the gate counted the row. Nothing else in the command sees it: that subject holds one token, the token belongs to one subject, and an empty string is not `NULL`. The package never writes an empty token, so the exemption is gone. Only a keyed ledger was affected, because without `tamper_evidence_key` there is no root proof to require, and only on SQLite and MySQL: PostgreSQL's `uuid` column refuses the empty string on its own.

## [0.28.0] - 2026-09-13

### Added

- **`legal-consent:check-drift` says whether the text changed or only the way it is rendered.** A published version now records the hash of the source it was rendered from and a fingerprint of the renderer that rendered it, so a differing document is reported as one of four cases instead of always as *"source differs — publish a new version and set its materiality"*: the text changed, only the presentation changed, both changed, or the version predates these columns and cannot say. The case that made this necessary is the table fix: registering CommonMark's table extension changed the HTML of every published text holding a table, and every one of them was reported as an edit nobody had made. Migration `0001_01_01_000030` adds the two columns; both are nullable and neither can be filled for a version published earlier, because the bytes that produced it are gone.
- **`legal-consent:rerender {key?} {locale?}` re-freezes a version whose rendering moved and whose text did not.** It publishes the identical text again under the next patch version and the silent notice mode — no re-consent, no notice, no materiality decision, because nothing anybody can be bound by has changed — and it refuses any document whose text really did change, or whose active version is too old to prove that it did not. Without arguments it walks the whole configured matrix, which replaces editing a version number into every source file by hand, per key and per locale. The published row keeps its own bytes: the new version is a new row, because every consent in the ledger names the content hash it was given against.

## [0.27.0] - 2026-09-13

### Added

- **The consent settings screen says whether each voluntary consent is given.** Unless the embedding page asks for a Give button, which it does not by default, a consent that was not given showed as its bare title, and one that was given differed from it only by the Withdraw button beside it. Every consent row now carries its state in words, *"Given"* or *"Not given"*, in the plain and the WireKit view and in all seven bundled languages. A view published before this release shows no state until it is published again.

- **The consent settings screen can leave its heading out.** It opened with *"Your consents"* and offered no way to drop it, so a page that titled itself showed the same words twice, once as its own heading and again as the panel's. `<livewire:legal-consent.consent-settings :heading="false" />` omits it, and the three group headings then move up from `h3` to `h2`, so the outline keeps no gap. Both views follow the flag. A view published before this release always shows the heading until it is published again.

- **The WireKit consent settings panel can put an icon on its Withdraw and Give buttons.** An application that gives every action button an icon had no way to give these two one, so Withdraw was the only action on its screen without. `legal-consent.ui.icons.withdraw` and `legal-consent.ui.icons.grant` take a WireKit icon name; `null`, the default, renders the buttons as before. The plain views have no icon component and ignore both keys.

- **The consent settings screen can leave out a group with nothing in it.** `<livewire:legal-consent.consent-settings :hide-empty-groups="true" />` omits the contracts, the acknowledged documents or the consents while the subject has none, in the plain and the WireKit view. A deployment that never publishes one kind of document showed that group empty to every subject, under its heading, with nothing anyone could do about it. The default keeps all three groups, and a screen with every group empty still says that nothing is published.

### Fixed

- **The WireKit consent settings panel shows an empty state when nothing is published.** It showed one muted line alone in the panel, which read like something that had failed to load. It now uses `x-wirekit::empty-state`, with a title at the level the groups would have and a description of what will appear there, in all seven bundled languages. The plain view keeps its sentence.

- **The info-only banner no longer asks for an action it says is not needed.** Its link carried the re-consent label, so the banner read *"Updated — no action required. Review now"*, with the same words the countdown uses where acting is required. The link now names the document it opens, *"Read Acceptable-use"*, in both the plain and the WireKit view. A view published before this release keeps the old label until it is published again.

- **The deemed-consent banner says that silence binds.** During an objection window it showed the title, a countdown and *"Review or object"*, which read like a second deadline to agree by, and the § 308 Nr. 5 lit. b warning reached the subject only through the notice. Both views now repeat that warning, word for word from the notice, with the date the window closes: *"If you do not object by 2026-07-01, this will be treated as your agreement to the changes."* `ConsentBanner::deemedFor()` hands the date over as `objection_date`. A view published before this release shows no warning until it is published again.

- **The WireKit consent settings screen no longer doubles the space under its heading.** Its status region stays in the page at all times, because a live region inserted together with its text announces nothing, and while empty it still counted as a child of the spaced stack, so two gaps separated the heading from the first group. The empty region is now visually hidden, which keeps it in the accessibility tree and out of the layout, and it takes its place in the stack as soon as a status appears. A view published before this release keeps the double gap until it is published again.

- **A WireKit consent checkbox rendered inside a Livewire form shows its wording.** When the wording does not name the document's title, or the document has no URL, there is no link to set into the sentence, and the WireKit view left the checkbox slot empty, counting on the component to fall back to its label. Inside a Livewire render it never did: Livewire wraps the view's conditional in morph markers, the slot is no longer empty, and the checkbox rendered with no visible text and no accessible name, so a registration form showed an empty box beside a link. The slot now carries the wording itself in that case, as the plain view already did. A view published before this release keeps the empty slot until it is published again.

## [0.26.2] - 2026-09-13

### Fixed

- **The consent gate now stops a subject browsing in a language your legal texts are not translated into.** It read the documents a subject owes in the request locale and nowhere else, so an application with terms in `de` and `en` let everybody using it in Italian through: `Consent::outstanding()` answered empty, `EnsureLegalConsent` passed the request, and a new major version of the terms would never have reached them. Reported from a consuming application that offers seven interface languages. A mandatory document with no version in the request locale now resolves through the chain registration already walks, `fallback_locale` and then `default_locale`, and the first version found is the one the subject is held to. The gate shows it in the language it was published in, and accepting it records that locale. A version in the request locale still wins wherever one exists, and a voluntary consent is not resolved this way, because it is never owed. The banner, `statusFor()`, `hasCurrent()` and the settings screen read the same set. **Expect subjects in untranslated locales to meet the gate after updating**: they are the ones who were being let through.

- **`with('legalConsents')`, `whereHas('legalConsents')` and the other relation queries now work on PostgreSQL for a subject keyed by an integer or a native `uuid`.** Since `subject_id` became a string column for UUID and ULID subjects, the eager load and every existence query compared it against the subject's own key inside the SQL text, and PostgreSQL has no operator for `character varying = integer`, `bigint = character varying` or `uuid = character varying`: `User::with('legalConsents')` and `User::whereHas('legalConsents')` ended in `SQLSTATE[42883]`, while `$user->legalConsents` kept working. Reported from a consuming application on 0.26.1. The eager load now binds the keys, and on PostgreSQL the existence query behind `has()`, `whereHas()`, `whereDoesntHave()` and `withCount()` casts the subject's key to text, so `subject_id` stays bare for the index that serves the lookup. MySQL and SQLite convert on their own, and nothing changes there.

## [0.26.1] - 2026-09-11

### Fixed

- **The six trigger functions this package installs on PostgreSQL now carry a fixed `search_path`.** Without one, a function resolves its names through the search path of whoever calls it, and SQLens reported all six (`PGLS.functionSearchPathMutable`) in every consumer's audit and release report. A new migration pins them with `SET search_path FROM CURRENT`, the path the migration runs under, which is the one the functions were created in: an install whose tables live in another schema keeps resolving them there, and the delete guard, the one body that names a table, still finds `legal_consents`. The two guards that can create their functions again carry the same clause. All six run as `SECURITY INVOKER`, so the exposure was small. Run `php artisan migrate` after updating; nothing else changes.

## [0.26.0] - 2026-09-10

### Changed

- **The WireKit view variant now needs `pushery/wirekit` 2.47.0 or newer** — it needed 2.26.0. Nothing breaks if you are below that: the package serves its plain views instead, which are the same screens without the WireKit theming, and it has always chosen between the two on exactly this floor. If you use `ui.variant => 'wirekit'` explicitly, or leave it on `auto` and want the themed views back, raise your own `pushery/wirekit` constraint. The floor moved because the WireKit stubs stopped hand-rolling their busy state: every control that waits on the server now passes the component's own `loading-target` and `:disable-on-loading="false"`, which arrived in WireKit 2.47.0. The behavior a subject sees is unchanged — the control still announces `aria-busy` and still keeps its focus, which is the whole reason the hand-rolled version existed — but it is now the component's promise rather than seven copies of an attribute pair, and the component is what gets fixed when it is wrong. The re-consent screen keeps its visible, localized "working" label: the component's spinner carries no text, and that screen is the one a subject cannot leave.

## [0.25.3] - 2026-09-10

### Changed

- **The manifest now declares the PHP extensions this package's code actually calls** — `ext-ctype`, `ext-filter`, `ext-hash` and `ext-mbstring`. No code changed. What changed is that Composer says so at install time instead of letting the package install onto a PHP that cannot run it. The gap had a single root cause: the `illuminate/*` split packages declare no extensions at all — only the `laravel/framework` metapackage names them — so a package built against the splits inherits none. `hash` is the one worth naming: it carries the audit trail's fingerprint chain, which is exactly where a missing extension must not first surface as a runtime error. A contract test now holds both directions, so an extension the shipped code calls must be declared and a declared extension must have a call site.

## [0.25.2] - 2026-09-10

### Added

- The notice-modes documentation now carries the admissibility matrix: which `NoticeMode` each `DocumentType` admits, and which three combinations the publisher refuses outright with the reasoning kept apart, since they rest on different law. It sits before the section on what a major bump forces rather than after it, because that is where the decision is made -- the rules were previously discoverable only from the refusal, by which time the mode is picked and the text is written. A contract test holds the table to the two predicates in the source, so it cannot drift from what is enforced.

## [0.25.1] - 2026-09-09

**A patch, and it unblocks a release of a legal text.** Nothing is required of you and there is no migration; if you held a document back from your publish step because releasing it failed, this is the version that lets you stop.

### Fixed

- **A multi-locale release no longer deadlocks against its own lock.** `LegalDocumentReleaser::release()` takes the activation lock and then publishes each locale inside one transaction — and the publisher took the *same* lock name again, once per locale. A Laravel lock is not reentrant: the inner instance carries a different owner token, so it could only wait out its five seconds and throw `LockTimeoutException`. Every release failed on its own serialization, mid-transaction. Reported from a consuming application's production error tracker.

  **It survived to production because both lock sites are guarded by the same condition** — a cache store that provides locks and is neither `array` nor `null`. On the stores a test suite runs on, *neither* side locks, so the whole path is invisible to a suite configured that way; on `redis`, `memcached`, `database` or `file` both sides lock and the release cannot complete. Configuring `legal-consent.cache.store` for production, which the package recommends, is what turned it on.

  The rule that resolves it was already written down for `LegalDocument::activate()`, which has skipped its own lock inside a caller's transaction since the day it was written: **whoever opens the transaction owns the lock.** A lock taken inside somebody else's transaction is released before that caller's commit, so it never spans the write it appears to protect — false comfort, not serialization. The publisher now follows the same rule; the releaser, being the outermost writer, still always takes the lock, and a direct `legal-consent:publish` is unchanged in every respect.

  The store condition, the shared lock name and the two timeouts had three copies between them, one per caller — spelled `! LockProvider || Array || Null` in one place and `LockProvider && ! Array && ! Null` in another. They now live in one place, so a reader who checks one is no longer believing all three. That place is a new `Support\ActivationLock`, and it is marked `@internal` on purpose: it is an extraction of code that already ran in those three callers, it offers a consuming application nothing it can use, and it carries no backward-compatibility promise. A new type in the dist is the reason this is a patch rather than a minor, so it is worth saying which one it is.

## [0.25.0] - 2026-09-08

**A minor bump, and every entry answers a report from an application that installs this package.** Nothing here requires you to change anything: all three additions are opt-in, and an application that ignores them behaves exactly as it does on 0.24.0. What they have in common is that each replaces a workaround a consuming project was carrying — so if you are carrying one of these, this is the release that lets you delete it. `UPGRADE.md` walks the two that need a line of code.

### Added

- **`statusFor()` reads the active set from the cache the gate already uses.** It kept a private `legal_documents` query, so a consuming application that renders a consent banner out of every layout paid an uncached lookup on every full page view of a signed-in member — for a fact that changes a few times a year. Reported from exactly that shape. The banner itself was moved onto this cache earlier; this method is the sibling that was left behind, and `hasCurrent()` right above it had already made the same move for the same reason. Measured before and after on the common path: two queries become one.

  **Only the global half is cached, and that is the whole design.** The per-subject ledger fold stays uncached: a stale answer there either strands somebody at a consent gate or waves them past it. The active-document set has none of that risk and needed no new invalidation to reason about — the model flushes this cache on any write to `legal_documents`, with an after-commit listener on top for the release transaction's ordering. It also removes a divergence rather than adding one: the gate that enforces and the status map that reports it now read the same set, where before the gate read the cache and the map queried live.

  Two smaller consequences. The rows come back with the cache's wider column set instead of four hand-picked columns, so nothing downstream can meet an unset attribute. And the order is now `(key, id)` rather than whatever the engine returned, which is the order every other surface built on this cache already renders in.

- **The re-consent form can answer the question the gate actually asks.** With `gate.first_use` on, `EnsureLegalConsent` holds a subject on the **union** of what changed and what was never accepted, while a mount answered one of the two — so an application with a single consent route, which is the shape `routes.consent_name` describes, sent every first-use subject to a form rendering zero documents while the gate kept holding the next request. The package's own doctor already named the outcome: a dead end, not a loop. Reported from a consuming application that had written the missing branch itself, and the point of the report was that the branch is not an application decision — it inverts what the middleware computed two lines earlier, so every host with OAuth, magic links or invitations writes the identical one. Mounting with `answersGateQuestion` now renders both sets on one screen. What makes it more than a concatenation is the provenance: the method lands in an append-only ledger row, so each document is recorded with the question it actually came from — `first_use_gate` for one never accepted, `re_consent_gate` for one that changed since — within a single submit. A key in both sets is recorded as a re-consent, the stricter of the two statements. A mount that names a `method` is unchanged in every respect.

  It is a separate mount argument rather than a null `method`, and that was forced by a defect worth naming: a `#[Locked]` typed property mounted as null reads back as null on the mount request and as the property's own PHP default on every request after it. The form would have rendered the union, the subject would have ticked both boxes, and `submit()` — a later request — would have been back to the narrower question, dropping one acceptance behind a success message. Livewire also assigns a mount argument straight onto the public property of the same name, so a null against a non-nullable enum never reaches `mount()` at all.

- **The consent checkboxes can bind to a Livewire property.** Both shipped variants restored their state from `old()`, which is correct for a POST form and inert on a Livewire screen — `old()` is empty across a commit, so the component never learned the box had been ticked. A consuming application reported it after adopting `ConsentWordingLink` and finding it still had to keep its own checkbox surface for the two screens that matter most: the re-consent interstitial and the registration form. Passing `bind` now names a property holding one entry per field, and each control carries `wire:model="{bind}.{field}"` with no `checked` attribute beside it — the two together fight each other on every re-render, which is the defect the report described. Omit `bind` and nothing about either stub changes. The array is keyed by **field** rather than by document key, because `field` is already what the id, the `name`, the error bag and `RegistrationRules` use, and the one control that is not a document — the Art. 8 age attestation, named by its bare key — would otherwise be bound to a property no rule validates. Two consequences are yours rather than the package's, and both are documented at the seam: under a binding the stub contributes no tick at all, so the never-pre-checked guarantee (CJEU C-673/17) rests on the bound value starting `false`; and the opt-in accept-time hash goes inert, because Livewire submits no form and a hidden input is never sent.

## [0.24.0] - 2026-09-06

**A minor bump: fifty-three fixes and four migrations to run.** The install range does not move — `laravel/framework ^13.0`, `php ^8.4` — and no public API changed shape. Two of the fixes change behavior an installation can feel, so read `UPGRADE.md` before you migrate: a legal document published at a `0.x` version starts gating the subjects it was always meant to gate, and `ignoreMigrations()` no longer switches off the three scheduled sweeps. The one-active-version guarantee now holds on MySQL and SQLite as well as PostgreSQL — check for a duplicate active version before migrating, because the new index refuses to be created while one exists.

### Fixed

- **The WireKit consent checkboxes link the document name inside the sentence, like the plain ones do.** The capability shipped in one of the two views: the plain stub turned the title into the link where it appears in the snapshotted wording, and the WireKit twin kept repeating the name as a second link underneath — the exact shape the change was made to replace, for every application that renders the themed variant. Both now resolve it the same way, and the fallback is unchanged where it is still needed: a wording that does not contain its own title (a sentence saying "AGB" for a document called "Allgemeine Geschäftsbedingungen") keeps the separate link, because a text that cannot be reached breaks the clickwrap requirement (§ 305 Abs. 2 BGB). `aria-describedby` follows the shape rather than the presence of a URL — a link inside the label is already part of the control's accessible name, and describing the field by it reads the title twice on every checkbox of a registration page.

- **`legal-consent:publish --all` no longer fails on a document nobody has written yet.** A draft-backed source says its empty state means the text has not been authored — there is no file anywhere to freeze, because the text is written in the admin. The command treated that as a failure and exited 1, so a correctly configured installation with one such document could not put `--all` into a setup step or a seeder at all, out of a command whose own help says "idempotently". The distinction already existed and was gated on `--only-missing`, which conflated two different questions: which combinations to visit, and whether a source's empty state is a defect. The second is a property of the source, so it no longer moves with the flag. What has NOT changed is the case the strictness is for: a provisioned source with no text — a markdown-backed document whose file is missing from the deployment — is still a failure, and nobody is going to write that one in an admin screen. A skipped document is named individually rather than counted, so it cannot sit unpublished behind a green deploy. One visible consequence: the summary line now always carries its "without text" segment instead of growing one under `--only-missing`, so a log grep sees the same shape from every run.

- **A morph alias written as a number no longer takes two paths down with it.** `Relation::morphMap(['404' => User::class])` is a configuration Laravel accepts, and what PHP then holds is the integer `404` — a numeric string becomes an int the moment it is an array key, so `getMorphClass()` returns an int. Two closures in this package declared `: string` around exactly that call and therefore violated their own return type: the batch token resolve every notice sweep runs, and the objection-window sweep's `whereIn`. Both were fatal on the first subject, and the cast one line below the first of them — written for this case and commented as such — could never be reached to do its job. `mapKey()` needed the same treatment, because it hands the alias straight to a string parameter, so the path that mints a token for a subject who has none failed even after the closure was fixed. All three are cast now, and a guard holds the shape rather than the three sites: the pattern is idiomatic, it passes review, and it is fatal only under a configuration most installations never use.

- **An axe pass over every screen, in a real browser.** There was none: `axe`, `axe-core` and `injectAxe` appeared zero times across the tests and both manifests, with the control on the same scan finding twelve mentions of WCAG — so the suite talked about accessibility in a dozen places and asked a browser nothing. Every a11y arm that did exist is hand-maintained and point-wise, and has to be extended by hand when a screen is added; this is the only check on that surface which does not. It runs over the registration form, the re-consent screen, the settings screen, a published legal page and the WireKit admin editor, each asserting its own landmark first so a redirect cannot pass as a clean screen, and behind a control that axe was injected at all — an injection that stopped happening would report every screen clean forever.

  It found a critical violation on its first run, in the demo host rather than the package: two inputs carrying a placeholder instead of a label. Both are fixed, because a sweep measuring the host's defect instead of ours is worse than no sweep.

  Two measurements came with it. The registration form reflows at 320 CSS pixels with no sideways scrolling. And the consent checkbox's hit target, with no CSS applied, is 13 px inside an 18 px label — **both** under the 24 px minimum, which contradicts the assumption that the enclosing label rescues it. The sizing note in the stub says so now, with the numbers.

- **`acknowledgment` in prose, `acknowledgement` where it is an API value.** The shipped surface carried the British spelling in 41 files while `SECURITY.md` used the US form and the Packagist description used the British one — two shipped files contradicting each other. The guard could not see any of it, because the word was on neither of its lists: a word list is a check whose scope is exactly what somebody remembered, and it fails silently in the only direction that matters. Most of those occurrences are not a spelling mistake at all: `acknowledgement` is the `legal_basis` value a consumer writes in their own config, the name behind three translation keys and a DOM id, and renaming it would break every consumer that already wrote it for the sake of a dialect. Those shapes are masked individually, each with the reason, so genuine prose is still caught; the prose moved to the US form. Released changelog entries are left alone — they are the record of what was said at the time, and the scan now binds where a rule written today still can.

- **The translation note describes the floor rather than the present.** It said five of the seven bundled locales still announce the UI kit's own strings in English — correct when it was written, and no longer true: measured against the version installed here, all five resolve in their own language. The sentence described a version range in the present tense, which is the tense that goes stale without anyone noticing. It now says what holds at the declared floor, what changed since, and gives a one-line command to check the install in hand instead of trusting either sentence.

- **The banner countdown stops re-rendering once a second for a value that changes once a day.** Both countdowns took the component's default seconds place while the threshold beside them is a week and the value on screen is "N days left", so every authenticated page with an open change repainted an element per second, per document — a DOM write and a CSS transition each time, and the only continuous client work the package shipped. It buys nothing at that resolution. The seconds place is off at both call sites now, and the comment there says plainly what that does not do: the component's interval is unconditional, so what goes away is the rendered change per tick, not the timer. Narrowing the interval is reported upstream rather than worked around here.

- **Doctor says when the document cache resolves to a database-backed store.** The advice existed and only a docblock carried it: the enforceable set is asked for four times in a documented request, and on the framework-default `database` store each of those is a SELECT against the cache table, so the per-request memo hands part of its saving straight back. A consumer on a default install is in exactly that state, has done nothing wrong, and nothing said so — the command's checks mentioned neither cache nor store. It reads the resolved store's **driver** rather than its name, because a store called `database` may be backed by anything and a store called anything may be backed by the database. Reported, never enforced: `database` is a reasonable choice on a small install, and a check that refuses a working configuration is a check people stop running.

- **The touch-target guidance sits where the touch targets are.** It lived in the admin editor stub — one textarea and two buttons, seen by an operator at a desk — and was absent from the registration checkboxes, which carry one native checkbox per document, are what most consumers publish first, and render at roughly 13x13 px by default in Chrome. That is half the 24 px minimum, on the one screen a visitor cannot get past. The stubs still ship no CSS, so this is guidance rather than a rule; what changed is that it is now readable at the point where it applies.

- **`locale` and `version` fit the formats they hold.** They were `varchar(10)` and `varchar(20)`, and both are narrower than values that are perfectly well-formed: `ca-ES-valencia` is a valid BCP 47 tag at fourteen characters, `1.0.0-alpha.1+build.123` valid SemVer at twenty-three. The tight one is `locale`, and it is tight enough to hit ordinary traffic — `zh-Hant-TW`, `zh-Hans-CN` and `sr-Latn-RS` are each exactly ten, so a consumer serving Traditional Chinese sat on the limit and any variant subtag went over it. The failure was also invisible where people develop: SQLite ignores a `varchar` length completely, so the value round-trips at full length there, while MySQL 8.4 in strict mode refuses the row with `1406 Data too long` — green on the laptop, broken on deploy, the same divergence class the binary collation closed for identity. Migration 000028 widens them to 35 and 64 on MySQL and PostgreSQL and deliberately skips SQLite, where there is nothing to widen and an `ALTER` would be a full table rebuild that drops the proof triggers and turns the partial one-active index back into a full one. Run the new migration.

- **The MySQL half of the activation lock is proven rather than assumed.** Two files said in prose that MySQL has no partial index, so one-active-version rests on the application layer and a second active row would simply stand. That stopped being true when the generated `active_identity` column and its unique index arrived, and nothing tested the claim in either direction — the only arm nearby asserts the column exists, which a broken index would satisfy. A second active row is now inserted past the application layer and the database refuses it, with the count checked before and after so a refusal for any other reason cannot read as success.

- **The Spanish acceptance sentence names the document its own heading names.** The heading read `Boletín` and the sentence said `la newsletter`, so one locale called the same document two different things — and it was the only one of the twenty-one shipped locale/type pairs where the title does not appear in its own sentence, which is what lets the name itself become the link. Spanish readers therefore got a layout no other locale gets: a separate link below the sentence instead of an inline one. Dutch is the other locale that translates the term, and it translates both halves; Spanish now does too. The class that locates the title claimed a measurement over "fourteen published rows (seven locales, two documents)" — the third consent type had never been in it, and that is exactly where the gap sat. The shipped language files are walked on every run now, so the count is measured instead of quoted.

- **A status region that also takes focus is announced once now, not twice.** Both legal-text-manager stubs carried `role="alert"` with `aria-live="assertive"` on the element that receives focus after a release — so assistive technology said the message twice: once as a live-region interruption, once as the accessible name of the newly focused element. Dropping the focus move instead is the worse trade, because it drops a keyboard user on `<body>` immediately after an irreversible action; the move is already immediate, so politeness costs no urgency. Both twins now match the package's other focus-moving regions, and a new arm holds the rule over every shipped view rather than over the one screen that got it wrong — which is how it went wrong in the first place, with each stub read against its twin and neither against the rule. On the registration checkboxes the same duplication had a different cause: where the document title appears inside the consent sentence, its link sits inside the `<label>` and is already part of the accessible name, so describing the field by it read the title twice on every box of a registration page. The description is now emitted only for the shape that renders the link as a sibling.

- **Every control that waits on the server says it is waiting.** Nothing in the shipped Livewire stubs reported an in-flight request — not the re-consent submit, which is on the one screen a subject cannot leave without acting. Fifteen of the sixteen controls across both variants now carry `aria-busy` for the duration, and the re-consent submit adds a visible localized label beside it. The sixteenth is the WireKit release button, which tears down its own dialog in the same click and is out of the document before the response arrives — the wait there is reported by the status region the close reveals. The busy state is deliberately not `wire:loading.attr="disabled"`, the common idiom: `disabled` blurs the control the user just activated, so focus falls to `<body>` for the whole in-flight window — the same failure the status regions' focus move exists to prevent, except on every request rather than in one edge case. The WireKit twin looked like it already had this and did not: `loading-target` only scopes a spinner switched on by the component's `loading` prop, which the call never set, so the attribute rendered nothing at all. Both variants now carry the identical pair, so a publish flag cannot change how a wait is reported.

- **Two comments no longer explain a mechanism that does not run on their page.** The settings stubs said their live region was kept permanently in the DOM because a region inserted together with its text is not announced. That is true of the Livewire views, which morph the region in place, and it is false here: withdrawal answers a POST with a redirect, so the message arrives in a fresh document alongside the region carrying it, and a live region present at page load has no mutation to report. The banner stub already said this correctly about itself; these were the copies that did not. The roles are kept for what they do buy — naming the message in reading order, where it sits directly after the heading.

- **The quality-bar paragraph no longer claims something the release does not do.** The README and `CONTRIBUTING.md` both said the full gate includes mutation testing and runs before every release. The gate recipe chains statics, coverage, browser and asset checks — no mutation step — and the pre-push hook says so in its own words. Mutation runs on its own schedule and is deliberately not part of a release: a score is a measurement to act on, not a number to hold a version behind. Both paragraphs say that now. Two dead translation keys are gone from all seven locales — `changes.heading` and `changes.impact` are rendered nowhere, because the notice emits the operator's own headline and impact text directly; rendering them instead would have changed a mail body that gets hashed into an append-only row, which is a different decision than removing two strings nobody reads. `cache.prefix` reaches the configuration reference, and a config comment that pointed *"above"* at a value fourteen lines below it no longer points anywhere.

- **The re-consent gate keys the one list that shrinks, and two guards stopped being able to miss a component.** The pending list loses an entry on every successful submit, so the node at position zero changes identity — and the server renders no `checked` attribute, which means a ticked box lives only as a DOM property with nothing in the markup to reset it. A box that survived that swap would be a pre-ticked checkbox the subject did not tick in this round, which is the Planet49 condition (C-673/17) the view's own header cites. Both view sets now key on the document rather than the position. The client-trust ratchet derived its component set from a hand-entered list while calling itself *"every public property of a shipped component"*; it reads the provider's registrations now, so a fifth component cannot arrive unaudited. And the branch that refuses a tick made while its document was not outstanding — the only protection left once there is no render-time hash to compare — had no arm entering it: without it the submit does not merely record the wrong version, it dies on an undefined key.

- **Four places where the framework already had the answer.** A change-description line collapsed its whitespace by hand with `\s+`, which does not cover the class of character that makes this matter: a zero-width space survives it and leaves a line that is non-empty and invisible — in a change notice whose body is hashed into an append-only proof row. `Str::squish` strips it, along with the soft hyphen and the byte-order mark. All eleven console commands now carry `#[AsCommand]`, which lets the runner learn a command's name without constructing the class: without it every `artisan` invocation eagerly builds all eleven, measured at 0.68 ms and 181 KB per process, paid by `artisan --version` and by `schedule:run` every minute. `optimize:clear` now reaches the rendered documents — without that registration it left them behind for up to `cache.ttl` seconds (86 400 by default), so an operator clearing the cache kept being served the old legal text. And a docblock that described a model hook sat stacked above a constant, where PHP attaches only the last one: it was invisible to reflection and to every editor, and it appeared to document something else.

- **Five arms that could not fail now can, and one of them was hiding a fact about the schema.** A branch guarded on the database driver short-circuited with `expect(true)->toBeTrue()` — and the fast suite IS that driver, so on every ordinary run it asserted a tautology and reported a pass, indistinguishable from the real check running. Its comment chose that over a skip deliberately and inverted the visibility it was after: a skip shows as `s`, a tautology shows as a green test. The reason it gave was also wrong — the engine carries the two triggers it claimed were absent, so the raw check it was excusing itself from works there and now runs everywhere. Elsewhere: two arms asserted only a zero exit from a command that reports its findings by warning and returns success either way; one asserted the absence of two strings the component cannot produce, over a screen that could have rendered nothing at all; and one asserted a control's absence with a different needle than its presence, so the negative half could pass because that string appears nowhere.

- **The suite now counts what it does not run, and holds the switch that makes the database half mandatory.** Forty-four call sites skip a test — most of them correctly, because a WireKit view cannot render without WireKit and a PostgreSQL arm cannot run without PostgreSQL — and nothing anywhere counted them: no skip budget, no `--display-skipped`, no ceiling. A skipped arm and a passing arm both read as *not a failure*, so a suite that skips a little more each month reports the same green either way. There is a budget now, with a floor as well as a ceiling: the floor is what fails if somebody clears the ceiling by deleting the skips instead of the reason for them. The second half is sharper — removing the one environment variable that turns an unreachable database from a skip into a failure is a one-line deletion that leaves every guard green while two hundred arms go quiet, and one guard rests a whole arm on that variable being set while only ever checking the services beside it. The lanes are discovered rather than listed, so a new one arrives held.

- **Three localization guards can no longer empty themselves.** Every arm of the parity suite walks a constant of seven locales, so an eighth catalog added by hand was visible to none of them — not file parity, not key parity, not placeholder or plural-selector parity — and shipped to consumers unchecked, which is the state the suite exists to prevent. The set is held in both directions now: the constant stays, because seven is also a promise and discovering the set alone would let somebody delete a locale and stay green. The terminology and typography guards walk hand-written key lists and skip a key that is not in the catalog, correctly, so a key renamed across all seven takes parity with it and leaves those guards walking one term fewer, forever, reporting no violations either way. Each now records what it actually read and fails when that set shrinks, and the typography guard derives its locale set from what ships instead of restating it.

- **A VCS consumer can no longer receive build output, a dependency tree or editor state.** The release audit classifies every top-level entry as SHIP, STRIP or IGNORE, and only the first two were held against the archive-exclusion list — its own header said *"every entry classified STRIP"*, and the guard was written to match it. All fourteen IGNORE entries answered `unspecified`: none of them is tracked, which is why it never showed, and `git add -f build/bundle.js` is one command after which `git archive` hands that file to every consumer pulling the package as a VCS repository, with all four guards green. The two entries classified BEFORE they exist were worse off still: the arm skipped any path that was not on disk, so the one case pre-classification exists for was the one case never verified. Both forms of every entry are probed now — the path and a child under it — because a bare `dir/` leaves the directory itself `unspecified`, and `git check-attr` answers for a path that is not there.

- **The helper three CI guards depend on is itself guarded now, and writing its fixture found a second hole.** `resolveYamlAliases()` resolves a lane's YAML anchors before the PHP, database and browser pins are read — and none of the three red proofs used an anchor, so switching the resolution off left every arm green while two of the four lanes dropped out of the scan entirely. It reddens two arms now. The fixture also exposed a shape the image extractor could not see at all: an anchor declared on the `image:` line itself, where the pattern's `\S*` stops at the space and the line contributes nothing. No lane writes it that way today — which is precisely why nothing was red, and why it would have been a lane silently exempting itself from every version check the day somebody did.

- **Two guards that could not fail are now able to.** The enum-label arms all built their expectation out of `$case->label()` — the thing under test — so they asked whether the keys resolve, whether they are distinct, and how many there are. Swapping `ReviewState`'s two `match` arms left all three green while the admin screen reported *"Reviewed"* for a draft nobody had read: a compliance statement, wrong, on the surface whose whole job is to say whether a human signed off. Six permutations of `BlockingReason` do the same to a release refusal, and there was no second line of defense — those keys appear nowhere else in the suite. The expectation now comes from the case NAME, which no `match` arm can move. And the most prominent leak arm had no positive control at all, so green over 248 files and green over none read identically; its own neighbor plants four leaks and says *"the belt must BITE"*. It counts what it scanned, inside the loop it guards.

- **A release that adds a feature and touches no documentation now says so.** The portal sync is triggered on the paths the documentation source lives under, so it fires correctly — and a release that adds a screen without touching a page fires nothing at all. Measured at 0.23.0: 94 files changed since 0.22.0, none of them documentation, while the release's headline was a new feature; the page describing that screen said nothing about it on the published site. The trigger cannot know better, because it sees paths and not intentions. The release now compares its own `### Added` section against what moved in that source since the previous tag and prints a warning when the answer is nothing. It is deliberately a warning: plenty of additions genuinely need no page, and a release gate that blocks on a judgment call is one people route around — what was missing is that "deliberately left alone" and "nobody thought about it" produced the identical silence.

- **The retention sweep reads an index instead of scanning the whole ledger.** `legal-consent:prune` filters on `accepted_at` (and `sent_at` on the notice ledger), and no index led with either — both sat fourth in a `subject_doc_time` index, unreachable as a prefix. The pages that DELETE were never the problem, which is why this looked fine: in an append-only ledger `id` and `accepted_at` correlate, so those are cheap primary-key range scans. The expensive page is the last one, the one that finds nothing — and in normal operation a scheduled run deletes nothing at all, so that page is the entire cost of every run, growing with the ledger. Measured on PostgreSQL 18 over 50 000 rows: a sequential scan removing all 50 000 rows by filter, 1 471 shared buffers and 4.684 ms, against an **index-only** scan with zero heap fetches, 11 shared buffers and 0.029 ms. Migration 000027 adds `(accepted_at, id)` and `(sent_at, id)`; `id` is the second column because the sweep pages by it. Run the new migration.

- **The shipped WireKit views name the floor the package actually applies.** Five places told a consumer they needed `pushery/wirekit >= 2.13` or `>= 2.17.1`, while the provider serves the WireKit variants only from `2.26.0` — so somebody who followed the comment got the plain stubs and no explanation. The lower numbers are not merely stale: below 2.26.0 WireKit announces its own screen-reader strings in English whatever locale the page is in, which on a legal deadline is not cosmetic. A new arm derives the floor from `WIREKIT_MINIMUM` and fails on any lower version named in a shipped file, exempting only a number a sentence marks as history.

- **A legal text the HTML parser gives up on is refused, instead of being hashed as a fragment.** The sanitizer called `libxml_clear_errors()` on its way out, so every parse message went unread — including the one that says the parser stopped. libxml has a hard nesting limit of 256 elements: measured, 500 004 bytes of input came back as 6 375, with no error, no warning and no log. `content_hash` is taken over the sanitizer's output, so the append-only row then asserted that fragment was the text somebody agreed to while the operator had published something else — the one question this package exists to answer, answered wrongly and silently. The refusal keys on the error LEVEL rather than on a message, because recovering from messy markup is what an HTML parser is for: unclosed tags, stray closing tags, unquoted attributes, smuggled entities, CDATA, processing instructions and NUL bytes each parse in full and are unaffected, and all seven are held by arms. On the editor screen it arrives as a status line rather than a 500, on save and on a machine translation alike — the translator's output travels the same pipeline and is not privileged.

- **Delivery proof is promised for the three modes that announce, not for all four.** The README and the portal index said *"four notice modes … each with delivery proof"* — and the portal contradicted itself inside one sentence, *"an editorial change is silent … each with durable-medium delivery proof"*. `SilentEditorial` is not in the notice sweep's selection, so it never writes a proof row: there is nothing to prove, which is the point of the mode. A new arm derives the count from the sweep's own `whereIn`, so a mode joining or leaving it fails a test rather than a reader.

- **The Art. 17 reasoning for keeping `notice_body` names the code that actually carries it.** The comment justified retention with *"`renderProof()` takes a version and no subject"* — there is no `renderProof()`, and the method that does the work, `WriteNoticeDeliveryProof::render()`, IS handed the subject and passes it to `toMail($notifiable)`. The conclusion still holds and the reason is narrower than it claimed: the three shipped notifications build the body from the document alone and never read the notifiable. That puts the guarantee in those classes rather than in a signature — and makes the existing caveat sharper, because subclassing `ChangeNotification` is a documented seam.

- **`ignoreMigrations()` no longer switches off three legally owed sweeps.** The schedule gated `legal-consent:dispatch-notices`, `legal-consent:close-objection-windows` and `legal-consent:prune` on `self::$runsMigrations`, and that flag carries two meanings: its own docblock offers it for publishing the migrations and running them from the host app — the tables then EXIST — while the 0.16.1 upgrade note read it as declining them altogether. The schedule believed the second reading and the documentation advertised the first, so a consumer on the documented publish path silently lost the change notices owed under § 308 Nr. 5 lit. b, the closing of every objection window (silence never bound), and retention under Art. 5(1)(e). No error, no warning, tables present. The registration now asks whether the tables are **there**, which is the fact the commands depend on; it sits inside `callAfterResolving`, so a web request never pays for the check, and a fresh install self-heals on the first `schedule:run` after `migrate`. `ignoreMigrations()` keeps its documented meaning and no new configuration appears — splitting the flag in two would have added public surface, and narrowing its meaning would have made the published publish path unusable.

- **On MySQL the ledger verifier compares identities as bytes, so the two forgeries it exists to find are visible again.** Its subject↔token fold groups in SQL, and GROUP BY follows the column's collation — every collation Laravel configures by default is case- and accent-insensitive and PAD SPACE. Measured against a real MySQL 8.4: two `subject_token` values differing only in case collapse into ONE group, and `subject_id` `'5'` against `'5 '` likewise, so the fabricated second chain and the stolen token arrived in PHP already merged and were never reported. The grouping is now `CAST(… AS BINARY)` there — the same repair, for the same reason, that the proof trigger already carries. PostgreSQL's default collation is deterministic and SQLite compares BINARY, so neither needed it, and that is asserted on both engines rather than assumed: the defect was invisible precisely because the suite that covered it runs on SQLite.

- **The floor guard now pins the constraint, not merely that a reason exists.** `narrowFloorReasons()` matched KEY SETS, so a package that already carried a reason could be narrowed further and every arm stayed green — measured: raising `league/commonmark` from `^2.9` to `^2.20` passes the whole file while locking out 2.9 through 2.19. `laravel/framework` and `php` were safe only because each had a literal arm of its own, which left the single package with an advisory floor as the one a raise could slip through. `narrowFloorPins()` holds the exact constraint of every narrowed floor in both directions, and each pin's version has to appear in its own reason so the two cannot drift.

- **A legal text in another language than the page now says so.** `lang=` appeared zero times across all fifteen shipped views, while `hreflang="de"` was already on the checkbox link — so the render path and the data both worked, and the attribute a screen reader actually switches its voice on was the one missing. `hreflang` names the language at the far end of a link; WCAG 3.1.2 asks about the language of the PARTS, and the part here is the consent sentence itself: spoken with the page's phonetics, "Ich akzeptiere die Allgemeinen Geschäftsbedingungen" on an English page is not something a subject can be said to have understood (Art. 7(1)). It is not an edge case — a mandatory document published only in the default locale still binds and appears in its own language, and a RETIRED holding is deliberately shown in the language the subject read it in. `ConsentPresenter::settingsFor()` selected `locale` and dropped it before building the entry, so no settings view could declare it at all; it is in the entry now, and every consent surface in both view sets — checkboxes, settings, the re-consent gate — declares the language where it differs from the page and stays silent where it does not.

- **Thirteen counts in shipped prose said something the code had stopped doing, and the derivable ones are now derived.** Each was true when written and stopped being true when something was ADDED — the direction nothing notices. The README and the portal index called the ways to record consent "three" (Way D arrived in 0.20.0, and the README said "four" seventeen lines further down) and promised "a worked example each" for the notice modes (three of the four have one). `optional-features` said all four capabilities turn on with a single config switch — the double opt-in has none, it is on as soon as `double_opt_in.confirm_within` carries a duration. The configuration reference and migration 000001 still said MySQL and SQLite leave one-active-version to the app layer, which migration 000025 ended. `ProofColumnGuard` named two migrations that rebuild a guarded table inside the wrapper (there are three), the service provider said two publish groups write to the host `users` table (one does, by dropping columns), `LegalDraftWriter` claimed three writers of `source_hash` and then listed two, `ReleaseOptions` said eight fields where there are seven, the notice-table migration named a column that lives on the ledger, and the command reference documented `publish {key}` for a `{key?}` argument and omitted `dispatch-notices --force`. The portal's `statusFor()` example showed seven of nine keys — missing exactly the two 0.23.0 was cut for. Five new arms derive the counts they can from the enum, the page headings, a live `statusFor()` call, the migration tree and the registered commands, so the next addition fails a test instead of a reader.

- **An objection and a termination now say so, on both components.** `ConsentSettings::object()`, `ConsentSettings::terminate()`, `ReConsentForm::object()` and `ReConsentForm::terminate()` wrote their append-only ledger row and left `status` empty with `statusNonce` at `0` — measured on all four. The aria-live region the package ships for exactly this (WCAG 4.1.3) therefore said nothing, and the `x-effect` focus move keyed off that nonce never fired, so focus dropped to `<body>` (WCAG 2.4.3) right after the most irreversible action on the screen. The control that was clicked is usually gone from the next render, so the honest reading was that nothing had happened; the natural response is a second click, and a second click writes a second row that the ledger cannot take back. Two new keys — `objected_confirmation`, `terminated_confirmation` — ship in all seven locales. Six existing arms called these four methods and could not see the gap, because every one of them asserted a database row or an HTTP code, where a silent success and a loud one are identical: there is now an arm per action over the MESSAGE, and a reflection ratchet that fails on any future public component action that neither announces nor is classified as deliberately silent.

- **The legal-text editor refuses an unknown key, an unpublished locale, and a date it cannot read.** Three defects on one screen, all reachable through the mount the documentation tells you to write. An unconfigured document key reached the source factory, which has nothing to resolve for it, and left as a 500. A locale outside `legal-consent.locales` was accepted silently, and then `releaseDeemed()` published the CONFIGURED locales — measured: an editor mounted on `fr` took the text, reported it reviewed, released `de`, and told the operator that »terms« was released; the text just written was not published and nothing said so. Both refuse with 404 now, the same refusal the manager already made. The date fields were worse than either, because they bound people: `CarbonImmutable::parse()` turns `x` into TODAY and `31.02.2026` into `2026-03-03`, so an objection window could open and close on the same day, or move by days, and be frozen into an append-only proof row — and its loud path threw `InvalidFormatException`, which extends `InvalidArgumentException` and no `catch` in that method takes, so a mistyped date left as a 500. A format parse alone does not fix it: `createFromFormat('!Y-m-d', '2026-02-31')` also returns `2026-03-03`. The value is parsed by format AND round-tripped, so a date that does not print back as what was typed is refused by name — every unreadable field at once, through the status line the screen already uses for a rejected window. An empty field still means *not stated*, unchanged.

- **One active version is now enforced by the DATABASE on every engine, not only on PostgreSQL.** Migration 000001 gave PostgreSQL a partial unique index and said in its own comment that *"MySQL/SQLite rely on the app-layer guard"* — a lock taken on the configured **cache** store. `array` is process-local, `null` grants every lock, and a store that is no `LockProvider` cannot be asked at all; when it could not serialize, the package logged a warning and wrote anyway. So on two of three engines the one question the ledger answers — which text was in force when somebody agreed — rested on an optional, swappable, non-durable component, and two concurrent releases could leave two rows with `is_active = true`. SQLite now takes the identical partial index (it has supported them since 3.8.0) and MySQL the generated-column equivalent, so a second active row is impossible whatever the cache does. The lock is unchanged and becomes honest: it turns a constraint violation into an orderly wait rather than standing in for the constraint. Run the new migration.

- **The change-description freeze no longer opens on a partially loaded row.** Both guards asked `getOriginal('state')`, which reads out of the model's original attributes — so a row fetched as `select(['id', …])` has no state there and the answer is `null`. `null` is not `Published`, so the write went through on a frozen row: the one the guard exists to refuse. Partial selects are ordinary in this package, and on SQLite these hooks are the only protection, because the database triggers cover PostgreSQL and MySQL. The guards read the stored row when the caller did not load it, and refuse a row they cannot find rather than waving it through.

- **The shipped source no longer describes how the package is checked.** Measured against the published v0.23.0 dist: twelve source files talked about the nightly mutation run, and one carried an internal finding number — all of them in comments, which for a library ARE the product, because a consumer reads them in `vendor/`. Every one of those comments said something true and worth keeping; they say it now in terms of the code rather than of a test lane. The guard behind them read five markdown files and never the shipped code, which is why a path scan over that code found nothing: the leak was vocabulary, not paths.

- **A lawful retention prune no longer leaves the ledger reading as tampered.** The writer sets `root_proof` only on the row that OPENS a chain. A prune that removes that row makes the next one the opener, and the re-link moved its pointer to genesis without giving it the proof — so `legal-consent:verify-ledger` reported *"chain opened after the boundary with no root proof"*, its wording for a fabricated chain, on an Art. 5(1)(e) deletion an operator is obliged to perform. It did not heal, because the next prune no longer collects that token: its first link already points at genesis. The re-link writes the proof now. `root_proof` sits outside the hashed columns beside `prev_record_hash`, so this changes no row hash, and unkeyed it is a no-op.

- **A tamper-evidence check that cannot run no longer passes in silence.** With `legal_ledger_markers` absent — an installation that never ran migration 000024 — the root-proof check is skipped, and `legal-consent:verify-ledger` reported such a ledger as intact under a note promising that editing history requires the secret. Measured: a fully fabricated chain (fresh token, genesis link, no root proof, for a subject who never consented) verified clean, while the identical row is caught once the marker exists. The command now says the check did not run, on both outcomes. It deliberately does not fail — treating a missing marker as boundary zero would demand a proof from every chain in a database the feature never reached, which is the shape of guard that gets switched off rather than read.

- **`legal-consent:doctor` reports the tamper-evidence posture.** Two states it never named: the feature switched on without a key (the operator asked for the guarantee and holds the weaker half of it), and an unstamped chain-root boundary. Both are gated on the feature being ON, because it is off by default and a warning that fires for every consumer who never asked for it is one nobody reads.

- **The ledger verifier no longer reads a clean multi-tenant ledger as forged.** The subject token is minted per tenant, so one person legitimately carries a different token in each — while the binding check read past the tenant scope and grouped on `(subject_type, subject_id)` alone. Two perfectly correct rows therefore reported a second chain fabricated for that subject, and a multi-tenant installation could never verify green. The same pass fixes the opposite error in the sibling check: it counted distinct `subject_id` with no `subject_type`, so a token carried on two different subject CLASSES with the same primary key counted as one subject — which is exactly the theft that check names in its own message.

- **The one-active-version migration is safe to run twice, and repairs an index a table rebuild degraded.** Both arms checked the wrong thing, in opposite directions. On SQLite `CREATE UNIQUE INDEX IF NOT EXISTS` treated the index NAME as the constraint — a table rebuild reconstructs indexes from a schema state that carries no `WHERE` clause, so the partial index comes back FULL under the same name, binding every version of a key rather than only the active one, and `IF NOT EXISTS` then left it there. The predicate is read back from the catalog now. On MySQL there was no check at all: there is no `ADD COLUMN IF NOT EXISTS`, so a second run died on a duplicate column while the SQLite arm beside it was idempotent.

- **Both operator manuals name the third failure-only heartbeat.** They said "alert on those two by name" and listed `legal-consent:dispatch-notices.held` and `legal-consent:close-objection-windows.unproved`. There are three: `legal-consent:dispatch-notices.deficient` has been sent since 0.19.0 and neither document mentioned it. It fires when a change notice went out WITHOUT its mandatory content — § 308 Nr. 5 lit. b makes the silence warning a validity condition, so silence cannot bind against those notices — which makes it the one alarm an operator most needs and the one they were told nothing about.

- **`Consent::forget()` is described per ledger.** The Boost skill said it strips five columns "from both ledgers". It strips five from the consent ledger and two from the notice ledger; the other three are not columns there. The erasure is unchanged — the description reached further than the code, in the direction that matters for an answer given to a supervisory authority.

- **The Livewire suggestion names all four components.** `composer suggest` listed `ReConsentForm` and `ConsentSettings` and left out `LegalTextManager` and `LegalTextEditor`, which are the only in-app way to author and release a legal text. That is the line on which an application decides whether to install Livewire at all.

- **The proof trigger no longer freezes a column the database derives.** `ProofColumnGuard` builds its trigger from every column except an operational allowlist, which is what keeps a proof column added later covered without an edit — and it therefore also enumerated the generated column the new one-active-version index needs on MySQL. That column is computed from `is_active`, so from then on every legitimate activation changed a "frozen" column by definition, and a fresh MySQL installation could neither deactivate a document nor publish a second version. Generated columns are excluded now. Nothing is given up: a generated column cannot be written directly at all, and every input of that expression — `key`, `locale`, `tenant_id` — stays protected.

- **The affected-subject index carries `tenant_id`.** Migration 000013 promises the notice sweep walks the population linearly, and `AffectedSubjectResolver` adds a `tenant_id` predicate whenever tenancy is enabled — one no index carried, so on a multi-tenant deployment that filter was a residual scan and the promise held only for the single-tenant case. It is the trailing column rather than the leading one: leading would serve the multi-tenant query and make the index unusable as a prefix for every single-tenant installation. Run the new migration.

- **`UPGRADE.md` no longer tells you that `0.5.0` ships no migrations.** It shipped two. The paragraph is corrected in place, marked as a correction, and now also states what migration 000014 does to a SQLite installation: dropping a foreign key there rebuilds the table, so a trigger you wrote yourself on `legal_consents` is dropped and not restored.

- **The enforceable set has a deterministic order.** Nothing ordered it, so the banner listed pending changes in whatever sequence the storage layer returned — one order on PostgreSQL, another on SQLite, and a different one again the moment an index was added. It is ordered by document key now.

- **A legal document published at a `0.x` version is now enforced, instead of counting as held by everyone.** The held-major fold uses `0` as its sentinel for *holds nothing*, so at `major_version = 0` the gate's `held >= major_version` was `0 >= 0` — true for a subject with an empty ledger. The document blocked nobody, `outstanding` was false so it was never offered either, and the settings screen reported it as accepted to people who had never seen it. A withdrawal was invisible for the same reason: an ending action drops the holding to the same `0`. Reachable through the ordinary path — `setVersion('terms', '0.9.0')` is accepted and `major_version` has no floor at 1 — so a product numbering its terms before 1.0 shipped a gate that enforced nothing. A holding is now a PRESENCE rather than a number, derived from the same single ledger fold, so the three states a `0.x` document could not tell apart — never accepted, accepted, withdrawn — are distinct. See `UPGRADE.md`: subjects who pass today will be gated after this upgrade.

## [0.23.0] - 2026-09-05

**A minor bump: two additions on the admin surface and four fixes, none of them breaking.** The install range does not move — `laravel/framework ^13.0`, `php ^8.4` — and nothing in `UPGRADE.md` applies, because no public contract changed shape. Two of the four fixes are behavior a consuming application can observe: a deleted document stayed enforceable until its cache entry expired, and a retention sweep could hit a driver error while repairing the tamper chain on a large ledger.

### Added

- **The legal-text editor can release with an objection window.** A deemed-consent change — one that binds if the objection window closes without an objection (§ 308 Nr. 5 BGB) — was implemented end to end: the schema carries the window, `LegalDocumentReleaser` takes it, and `legal-consent:close-objection-windows` closes it. No shipped screen could drive it. `LegalTextManager` states that the deemed and info-only modes belong to *"the editor controls or the CLI, not a button on an overview grid"*, and that sentence named two homes while only the command line had it — so an application with an admin UI had no in-app path at all, and a consuming application rebuilt the screen itself. The editor now carries three dates and the two flags, in both the plain and the WireKit stub. It stays out of the overview grid deliberately: a release that binds people by their silence is a per-change legal call, and the editor is the surface where somebody has actually read the text.

  A window that runs backwards or falls short of the statutory lead time comes back as a status message naming the package's own numbers, not as an exception — which is the point of having it here rather than only on the CLI.

- **`statusFor()` says WHICH version was accepted, and when.** Two keys, `accepted_version` and `accepted_at`. Until now the map carried `accepted_major`, which is a major — `2.0.0` and `2.7.3` are the same number — and no date at all, so building "what did this person agree to, and when" meant fetching `history()` as well and folding it per document key. That is not a one-liner (the history arrives ascending, `action` is a string rather than the enum, and the caller has to know `isAccepting()` is the right filter), and `history()` reads the whole append-only ledger with no limit — a cost that grows with data nobody deletes. The fold already happened inside the gate, so the values were there; they simply were not passed out.

  **Both are null once the holding ends**, in step with `accepted_major` dropping to 0. Keeping the last accepted version would report a withdrawn opt-in as still standing on a text, which is the same defect one column over that the withdrawal-aware fold was built to end. The historical fact stays in `history()`, whose job it is.

  `ConsentFake::statusIs()` fills the two keys when a test leaves them out, so existing fakes keep working and can never hand back a row shape the real manager would not produce.

### Fixed

- **Deleting a legal document no longer leaves it enforceable for the rest of the cache TTL.** The enforceable-set cache is flushed on every write to the table, and the flush finds the locales it has to clear from two places: the locales the application declares, plus the ones currently published. A DELETE removes the row that made the second half discoverable — so if `legal-consent.locales` is not declared, the locale of the document just deleted was in neither list by the time the listener ran, and its cached set survived. The gate went on enforcing a version that no longer existed until the entry expired.

  It bites in exactly one configuration, and not by accident: leaving `locales` undeclared is what lets a document be published in any language, which is the same setup a sibling guard was written for. The deleted row's own locale is now cleared from the model, which still carries the attribute at that point even though the table no longer does.

- **A retention sweep no longer risks a driver error while repairing a chain.** Both operations that lawfully remove ledger rows — the Art. 17 erasure and `legal-consent:prune` — rewrite the surviving rows to re-link the tamper chain, and both write them back with a multi-row INSERT. The erasure sized that write by a placeholder budget and arrived at 37 rows; the retention sweep chunked at a hardcoded 500, which at 24 columns is 12 000 placeholders. SQLite has shipped builds with `SQLITE_MAX_VARIABLE_NUMBER` at 999. A subject with 47 consent rows already produced a single statement binding 1104 of them.

  Where it bites, it bites as a hard driver error inside the transaction that repairs the chain, on the largest ledgers only, in a scheduled task. The budget is now derived from the row's own width in the one place both rewriters read, so the two cannot disagree again and the number stays correct as columns are added.

- **A record accepted exactly on the retention boundary is kept, not deleted.** The boundary between the two was never asserted, and it is the one this command promises: `legal-consent:prune` deletes what is *older than* the retention period, so a record at exactly the cutoff instant stays. It has always behaved this way; nothing failed if it stopped.

- **A record orphaned through only one subject column is now pruned.** Eligibility reads `subject_id is null OR subject_type is null`, but every case that reached it nulled both together, because that is what the package's own erasure does. A consuming application that clears just one — a morph-map migration, a foreign-key purge — left a row that no longer belongs to anybody and that the sweep would never collect, with the IP address and user agent still in it. Both halves of that rule are now held by a test.

## [0.22.0] - 2026-09-05

**A minor bump carrying two breaking changes and one security fix**, which SemVer `0.y.z` allows. The first break is a return type: `blockingLocales()` hands back a `BlockingReason` instead of an English sentence, so a release screen can be translated at all — the sentences themselves are unchanged and still reachable as `$reason->value`. The second only reaches you if you construct `DefaultConsentManager` by hand: its registry argument is nullable now, and a literal `[]` means *nothing is registered* rather than *do not filter*. The security fix closes a forged consent planted as a new chain at the public root, which `verify-ledger` reported as intact. Both are written up in `UPGRADE.md`, and the install range does not move: `laravel/framework ^13.0`, `php ^8.4`.

### Changed

- **The legal-text manager speaks the reader's language.** Two places bypassed the seven shipped catalogs and printed English whatever the locale. The review-state column rendered `ReviewState::…->value` — literally `draft` and `reviewed`, storage tokens that only look like labels in English — and the release column printed six hardcoded English sentences returned by a support class. Both now come from the catalogs, so a German compliance screen reads German. Reported by a consuming application; its own suite ran in English, where the output is correct, which is why nothing was red.

- **`blockingLocales()` returns a `BlockingReason` instead of a sentence.** `LegalDraftSet::blockingLocales()`, `ChangeItems::blockingLocales()` and `LegalReleaseNotReady::$blocking` now carry the enum. Returning finished prose left an application one way to translate a release screen — use the sentence as a lookup key — which breaks silently the first time the wording moves. The sentences themselves are unchanged and still reachable as `$reason->value`, so the exception message and anything logging it read exactly as before; only the type moved, and a type moving is something your tooling points at. See `UPGRADE.md`.

- **A failed `legal-consent:verify-ledger` now says whether the chain is keyed.** On a keyed installation that verdict has two causes and they call for opposite responses: tampering is an incident, a wrong or rotated `tamper_evidence_key` is a deployment mistake that has touched no row. The break list alone cannot tell them apart, because a key that does not match reproduces none of the stored links and every chained row mismatches — which is also what rewritten history looks like. The shape does tell them apart, so the command now says it: a key mismatch breaks **every** chained record, tampering breaks only the ones it reached. Check the secret before treating the output as an incident.

- **The documentation now says how strong the tamper-evidence secret has to be.** At least 256 bits from a cryptographic random source, never a passphrase, and kept out of the database backup. The reason is specific to this design rather than general advice: every chained row stores its content in the clear beside a MAC over that content, so a copy of the table is an unlimited supply of known plaintext/MAC pairs — the exact input an offline guessing attack wants, running at the attacker's pace with nothing here able to observe it. Both the published config and the documentation carry the generating command.

- **Creating an account no longer queries the database when no legal document is registered.** `RegistrationRules` resolved the locale chain and issued one `SELECT` per candidate *before* looking at the registry, then walked zero keys of the map it had just paid for. An age-gate-only installation — a real configuration rather than a contrived one — paid one to two queries on every `POST /register` for nothing. Calling it a micro-optimization undersells where it sits: this is the request that creates an account, the one an application can least afford to have depend on the database more than it must.

- **The enforceable-document cache key carries a payload version.** `0.5.0` changed what that key holds, from a serialized Eloquent collection to a list of primitive attribute rows, and kept the key name. On a shared cache store that is a hazard in one direction: code from `0.4.x` reading the newer payload hands the array straight through its `: Collection` return type and throws an uncaught `TypeError` on the per-request gate path. It cannot happen between two releases at or above `0.5.0`, where the shape has been stable — but a rollback or a mixed fleet crossing that boundary reproduces it every time. Versioning the key makes the two payloads unable to meet. Your enforceable-document cache is cold once after upgrading; the orphaned entries expire on their own TTL and nothing has to clean them up.

### Fixed

- **A Markdown table in a legal text renders as a table.** `RenderPipeline` built a bare CommonMark converter with no extensions, so a table came out as a paragraph full of pipe characters. The sanitizer had permitted `table`, `thead`, `tbody`, `tr`, `th` and `td` all along — the allowlist was describing a capability the package did not have, which is why nothing ever went red. It lands on exactly the wrong text type: a privacy notice or cookie policy is the document that lists recipients, purposes and retention periods in a table, and it was only visible on the rendered page. `TableExtension` alone, so autolinking, strikethrough and task lists stay off. If one of your sources contains a table, its rendered HTML changes and `check-drift` will say so — see `UPGRADE.md`.

- **The change-notice sweep could resolve zero subjects and notify nobody.** `AffectedSubjectResolver` scoped subjects to the version's tenant with `where('tenant_id', $version->tenant_id)`. On a model that was just created that attribute is `null` — it only becomes `''` after a refresh — and `where(…, null)` compiles to `IS NULL`, which matches no row of a `NOT NULL DEFAULT ''` column. With multi-tenancy enabled, a sweep run against an un-refreshed version therefore found nobody, dispatched nothing, and reported success. The tenant filter stays conditional on purpose: with tenancy off, a version belonging to a tenant must still reach subjects whose consents sit in the shared bucket.

- **Publishing a document and activating it now commit together.** The version row was persisted, and activation ran afterwards outside any transaction. When activation lost the lock race it threw `LockTimeoutException` and left the row behind — persisted and inactive, in an append-only table. That version was then unrepublishable: the next attempt met *"already exists with different content — bump the version before publishing"* for a version the operator never successfully published, and only a manual edit cleared it. The activation lock is taken outside the transaction, which is load-bearing rather than stylistic — `activate()` skips its own lock when a transaction is already open, so wrapping without lifting the lock out would have removed the serialization while looking like it added safety.

- **A cache flush now reaches every locale a document was published in.** The flush walked `legal-consent.locales` from config. That list is empty whenever the key is absent or not an array — and in exactly that case the publisher permits documents in *any* locale, so the one configuration that lets you publish in any language was the one where a publish, and `legal-consent:cache-flush`, forgot nothing at all. Not one missed locale: every one of them, while the command reported success. The published locales are now read back from the table, which is one `SELECT DISTINCT` paid on a publish or an explicit flush and never on the request path.

- **The legal-text manager announces a release the same way in both stubs, and moves focus afterwards.** The plain stub announced a release assertively; the WireKit twin announced the same irreversible act politely — so whether a screen reader interrupted for it depended on which view the application had published. Both now use `role="alert"` with `aria-live="assertive"`. The release is also confirmed in a modal that closes itself, which left focus on `<body>`: a keyboard user dropped at the top of the document immediately after an action that cannot be undone (WCAG 2.4.3). Both stubs now send focus to the status region.

- **The source-preview cache survives a hardened serializing store.** `LegalSourceRenderer` cached the rendered `Document` as an object. An application running a serializing store under `cache.serializable_classes` reads a cached object back as `__PHP_Incomplete_Class`, so the read guard rejected it on every hit and the renderer re-rendered and re-wrote on every call — a permanent silent cache miss that costs the full render each time and reports success throughout. It now caches primitive fields and rebuilds the object, the way the enforceable-document cache already did. The cache key is unchanged and needs no version: both directions across the change degrade to a cache miss rather than an error, unlike the sibling cache whose mismatch was an uncaught `TypeError`. Existing entries are re-rendered once and replaced. This is the preview and drift-check path, never the published text a subject sees.

- **The registration checklist no longer offers controls when nothing is registered for registration.** The checklist intersects the published documents with the configured registration registry, so the three sides — what the form shows, what the rules validate, what the recorder writes — resolve the same set. That intersection was skipped whenever the registry came back empty, because an empty array was read as "no registry was configured". Setting `ask_at_registration => false` on *every* document produces exactly that empty registry, and it is a real configuration: it says ask nobody at sign-up. The form then rendered a checkbox for every published document while the rules validated none and the recorder wrote none — a ticked box that goes nowhere, on a compliance surface. `DefaultConsentManager`'s fourth constructor argument is now `?array`, where `null` means no registry was supplied (a manager built by hand keeps the old behavior) and `[]` means nothing is registered. If you construct that class yourself and pass a literal `[]`, you were getting "show everything" and will now get "show nothing" — pass `null` for the old meaning.

- **`vendor:publish --provider` no longer reaches the opt-in publish groups.** `publishes()` merges every path into one per-provider map whatever tag it was given, and a provider named without a group hands that whole map back — so `--provider="…\LegalConsentServiceProvider"`, offered as a first-class interactive choice and the obvious thing to type, published the three groups the tag design deliberately withholds. Two of them write to the host `users` table: one drops columns, one backfills historical rows. The backfill's own no-op guard does not help the people who need it, because an installation without `terms_accepted_at` is precisely the one it skips. Those groups now live on a provider of their own; every documented `--tag=…` keeps working untouched, since tags are global.

### Security

- **A forged consent can no longer be planted as a new chain.** The chain root was a public constant, so an actor with nothing but `INSERT` on `legal_consents` could fabricate a consent nobody granted — a single row for a fresh `subject_token` pointing at that constant — and `legal-consent:verify-ledger` reported the ledger intact. The verifier resets its expectation to the root at every new token, and a row that is the only one of its chain has its hash compared against nothing. The row that opens a chain now carries `root_proof`, an HMAC over the token that only a holder of `tamper_evidence_key` can produce, and the verifier requires it.

  Existing chains are untouched and stay valid: a marker records the point from which proofs are required, so below it a missing one is history rather than a forgery. The marker carries its own MAC, because a boundary an attacker could raise is one they would move past their own forgery. That MAC doubles as the secret's identity — if it fails on a database nobody has touched, this environment holds the wrong key, and the command now says so instead of leaving it to be inferred from a break list that looks like tampering.

  Set no `tamper_evidence_key` and nothing changes; without a secret there is nothing to prove with. See `UPGRADE.md`.

## [0.21.0] - 2026-09-04

**A minor bump whose one behavior change arrives without opting in**, which SemVer `0.y.z` allows: the bundled Livewire actions and the web withdraw route are now rate-limited, on the same budget as the JSON API. Written up in `UPGRADE.md`. The declared install range does not move — it has been `laravel/framework ^13.0` and `php ^8.4` all along, and is now pinned so it cannot narrow quietly.

### Changed

- **The supported floor is Laravel 13.0 and PHP 8.4, and nothing may raise it quietly.** Neither number moves here — `require` has read `"laravel/framework": "^13.0"` since the manifest named the framework at all, and `"php": "^8.4"` since the first release. What changes is that both are now pinned literally, so an install range cannot narrow as a side effect of something else.

  The distinction being defended: `require` decides who can **install** the package, which makes it a promise to you rather than a report on what our test toolchain resolved. Those two come apart in one direction — a suite proves the package from the lowest version its toolchain will install, and below that the floor is read from the code rather than exercised. That gap is worth stating, and it is stated here; what it is not is a reason to raise the floor, because doing so locks out applications the package runs on perfectly well.

  `league/commonmark` keeps its `^2.9`, narrower than its major base on purpose: six advisories, four of them HIGH, are patched in 2.9.0. A security floor is about you, a toolchain floor is about us, and only the first belongs in `require`.

- **The README carries a `mutation ≥80%` badge.** It is held to the floor the shipped `composer mutate` script enforces, in both directions, so it can neither claim more than is checked nor go stale the next time that floor moves. There was deliberately no badge before: one that overstates what a gate enforces is worse than none.

### Security

- **The session-backed ledger writes are rate-limited, on one budget.** `routes.api_throttle` put a limit in front of the JSON API because behind it sits an append-only ledger with no de-duplication and no pruning by default, so an unlimited caller mints permanent rows. That reasoning is about the ledger, not about JSON, and the other ways in had nothing in front of them: measured, three `grant` calls on the settings screen wrote three `granted` rows and three `withdraw` calls after them three `withdrawn` rows. A Livewire request is one POST with a CSRF token, as scriptable as any other.

  The new `routes.web_throttle` (default `'60,1'`) covers the web withdraw route and the grant, withdraw, object and terminate actions of both bundled components, through the same middleware the route runs — including the host's Redis-backed one where `throttleWithRedis()` was called. One budget for the whole surface, keyed on the authenticated subject and kept apart from any `throttle:` the application applies to the same subject elsewhere. Past the limit the answer is `429`, and no row is written. `null` switches it off; a config published before the key existed receives the inline default, exactly as the API limit does.

## [0.20.0] - 2026-08-28

**A minor bump that carries one breaking change**, which SemVer `0.y.z` allows: `ConsentManager`
gains `firstAcceptance()`, so a custom implementation of the interface no longer satisfies it. The
bundled manager and `ConsentFake` already have it, so an application that uses either is unaffected.
Written up in `UPGRADE.md`, together with the one behavior change an installation meets without
opting in.

### Added

- **A first acceptance finally has a shipped surface.** `ConsentMethod::FirstUseGate` has described
  this screen since it was introduced — "the only place a first acceptance can happen when there is
  no registration form to put a checkbox on" — the registration recorder recommends it in as many
  words for a sign-in through an external provider, and the documentation told you to mount the
  bundled form with it. Mounted that way the form rendered **nothing** wherever the document had
  been published silently.

  It sourced its documents from `Consent::outstanding()`, which filters on the notice mode of a
  version CHANGE. A first acceptance is not a change: nothing was announced because nothing moved,
  so a document first published as a silent editorial version was never in that set — which is
  every privacy notice, and any contract published with `--editorial`. A subject who
  had accepted nothing was shown "everything current, nothing to do", while `statusFor()` reported
  the same keys as owed — the two surfaces disagreeing about one person, each correct for its own
  question.

  `Consent::firstAcceptance()` asks the other one: does this subject hold this at all. That is
  wider than "never accepted" — somebody who withdrew, declined or terminated holds nothing either,
  and is asked again rather than served without an agreement. The form picks its source from the
  method the mount declares, which is `#[Locked]`, so a screen cannot show one question and record
  the other.

  **It covers the privacy notice too**, which the previous surface structurally could not: a
  privacy notice may not be published as an active re-consent, for a correct legal reason, so an
  interstitial built on `outstanding()` collected the contract and never the acknowledgement —
  quietly, with nothing red and a data export that looked complete.

- **`legal-consent.gate.first_use`** (default `false`) — the enforcement middleware also stops a
  subject who owes a first acceptance. Read strictly: anything but a literal `true` leaves it off,
  because a gate that switched itself on for a truthy value would stop every subject of an
  application that never asked for it. Turn it on together with the screen above; without one the
  subject lands on the allowlisted consent route and is told nothing is due.

  If you have **published** the config, the key will not reach your runtime until you add it
  yourself: `gate` is a top-level block and the merge is flat, so your published block wins whole
  and the package default is not applied. It reads as `null`, which leaves the gating off — the
  safe direction, and a silent one. `legal-consent:doctor` names the key in its drift section.

- **`legal-consent:doctor` reports mandatory documents published while first-use gating is off** —
  the state a consumer cannot see for themselves, because nobody is counted and nothing goes red.
  It stays quiet when the gating is on: that is a decision, and a doctor that argues with decisions
  gets skipped on the finding that matters.

## [0.19.0] - 2026-08-27

### Added

- **`Consent::forget()` is documented on the facade**, so static analysis stops failing on the call
  the shipped Boost skill prescribes. A guard now holds the facade's `@method` list against the
  contract by reflection, argument for argument, because that list drifts by omission and nothing
  else notices.

- **`hasAcceptedCurrentLegalMany(array $keys)`** on the `HasLegalConsents` trait — the
  `hasAcceptedCurrentLegal()` question for several documents in one read instead of two queries per
  key.

- **`routes.api_throttle`**, defaulting to `'60,1'`. See the upgrade guide: a config published under
  an earlier version does not receive the key, and the package applies the default anyway.

- **Three exceptions that name what was refused**: `IncompatibleConsentActionException`,
  `LegalDocumentInEvidenceException`, `NoticeTimelineInvertedException`.

- **`legal-consent::ui.not_withdrawable`** in all seven bundled locales.

- **`--isolated` on all three scheduled sweeps**, which now implement `Isolatable`. Until now
  `withoutOverlapping` protected only the scheduler path, so a hand-started prune ran unguarded
  beside a scheduled one.

- **`retired` in the `statusFor()` map and in the settings screen.** Retiring a document does not
  end the consents recorded against it, so the holding stays — at the version the subject accepted,
  with its withdrawal control, flagged, and never as `outstanding`. `ConsentFake` returns the same
  key, which is the only way a consuming test can stay honest about it.

- **`LegalDocumentPublisher::previewWithMode()`** — the publish-time checks with nothing written,
  so `legal-consent:publish --dry-run` runs the rules the real command runs instead of reporting
  green for a publish it would refuse. Both paths call the same extracted guards; there is still
  exactly one source for the legal rules.

- **`SubjectKeyTooLong`**, thrown when a subject's key exceeds the 64 characters `subject_id`
  holds. SQLite truncated it silently while PostgreSQL and MySQL raised a bare SQLSTATE.

### Changed

- **The change-notice proof is written when the notice is DELIVERED, not when it is queued.** See
  the upgrade guide — the observable result of a working run is unchanged, and what changes is what
  a broken one leaves behind.

- **`Consent::record()` refuses an action the document's type cannot carry.** The ledger used to
  accept an objection against a consent, a consent given by silence, a `granted` on a privacy
  notice, and a double-opt-in confirmation with no request before it. The named transitions are
  unaffected.

- **A `legal_documents` row a consent points at can no longer be deleted**, by trigger and by model
  hook. Retiring a version with `is_active = false` is the supported route and still works, and so
  does deleting a version nobody ever accepted.

- **Withdrawal survives retirement.** `withdraw()`, `object()` and `terminate()` fall back to the
  version the subject actually accepted when no active version exists. Deactivating a document used
  to remove it from every screen while leaving the consent in the ledger as held — the subject was
  bound by a record they could no longer act on.

- **Tamper-evidence covers `tenant_id`.** Appended only when it names a tenant, so a single-tenant
  installation produces the same canonical bytes as before and keeps verifying with no action. A
  multi-tenant installation with tamper-evidence on must re-chain; the upgrade guide says how.

- **`legal-consent:publish` refuses an inverted notice timeline** and floors `notice_period_days` at
  zero. A hard-gating change could take effect thirty-one days before its own announcement and
  freeze that as `-31`.

- **`vendor:publish --tag=legal-consent` no longer copies the two opt-in migrations.** The umbrella
  tag ships what the package requires; the optional tables keep their own tags.

- **Terminology is now held per locale rather than per string.** A withdrawal was called one thing
  on the button and another in the confirmation, the imprint page had one name in the footer link
  and another as its heading, and free-of-charge termination was named two ways in Spanish.

- **The MySQL identity columns of `legal_documents` carry a binary collation.** The unique index over
  them decides whether two rows are the same document, and MySQL's default collation is case- and
  accent-insensitive where the other two engines are not.

- **The change-set freeze guard refuses an engine it cannot protect** instead of installing nothing
  and saying nothing — the same choice `ProofColumnGuard` already made, and for the reason written
  there: a migration that stops is recoverable, a table that only looks frozen is not. For
  PostgreSQL, MySQL and SQLite this is a no-op; a fourth engine already failed earlier in the chain.

### Removed

- **`notice_periods.dcd_termination_days`** from the published config. It is the § 327r Abs. 3
  free-termination window — a figure fixed by statute that a notice states, not a period before it —
  and nothing read it. A configuration key that offers to change an unchangeable number is worse
  than no key.

### Fixed

- **A subject with an integer key stopped using the ledger's indexes on MySQL.** 0.18.0 widened
  `subject_id` to `varchar(64)` so a UUID- or ULID-keyed subject fits alongside an auto-increment
  id. The binding did not move with it: a model with an integer key hands `getKey()` back as a PHP
  int, Laravel binds an int as `PDO::PARAM_INT`, and MySQL compares a `varchar` column against a
  numeric operand by casting both sides to floating point — a comparison that cannot use an index
  on that column. Every subject lookup on MySQL became a full scan of the ledger, and `2`, `'02'`
  and `'2.0'` became one value to a comparison that this table treats as three different subjects.

  Both fast engines hide it, which is why nothing went red: SQLite converts the operand through
  column affinity, and the pgsql driver sends parameters untyped so PostgreSQL infers `varchar`
  from the column. The narrowing now lives in one place, and the regression test asserts on the
  BINDING rather than on a query plan, which is the only portable way to hold it.

- **The consent gate read the subject's whole ledger on every request.** `outstandingFor()` runs on
  every authenticated request of an application that enforces re-consent, and it folded the entire
  append-only ledger to answer a question about a handful of enforceable documents — so the
  per-request cost rose with how long someone had been a customer, for rows the fold then
  discarded. It now restricts the read to the keys the answer can turn on.

- **Three shipped WireKit controls sent an uncompiled Blade directive to the browser.** A directive
  inside a component tag attribute is never compiled: the tag compiler lifts the attribute value
  out as a literal before the directive compiler sees it. `wire:click="releaseAll(@js($key))"`
  therefore reached the browser verbatim, for every key, with no console error and no log line.
  One of the three is the Art. 7(3) withdrawal.

- **The plain `consent-checkboxes` stub showed no validation error.** Twenty-one shipped error
  strings were unreachable there, so a failed mandatory consent was silent — to everyone, screen
  reader included. The message is now rendered, announced, and referenced from the field's existing
  `aria-describedby` rather than beside it (two of that attribute on one element means the browser
  keeps the first and discards the second).

- **Both consent banners rendered a dead call to action** when the embedding page passed no consent
  URL, which is the `href="#"` pattern 0.16.1 already removed from the withdraw button. There is
  now no link rather than one that goes nowhere. The same applies to the placeholder edit link in
  the legal-text grid.

- **The withdraw controller flashed an English exception message into a user-facing alert**,
  internal document key and enum value included, in every locale. It now flashes a translated
  sentence and logs the internal reason for the operator, who is the reader who can act on it.

- **The withdraw controller followed the `Referer` header unchecked** while its sibling in the
  re-consent form defends against exactly that. It now returns only to its own origin, and falls
  back to the configured home route otherwise.

- **Three documents showed a Livewire component name the package does not register.** The Boost
  skill, `UPGRADE.md` and the recording-consent guide all used
  `<livewire:legal-consent.re-consent-form />`; the registered alias is
  `legal-consent.reconsent-form`, so a consumer following any of the three got an exception on the
  first render.
- **An interrupted retention sweep left the hash chain broken and never healed it.** The repeat run
  reported success while `legal-consent:verify-ledger` reported tampering for good. The repair is
  state-based now rather than run-based.

- **`legal-consent:close-objection-windows` stamped a window closed for subjects it could not deem**
  for lack of proof, which killed the recovery path its own error message names.

- **`legal-consent:verify-ledger` walked the chain with LIMIT/OFFSET**, so a concurrent append could
  make it see one row twice and report a break that was not there. It is a keyset seek now.

- **`legal_change_sets.document_id` carried the foreign key that migration 000008 removed from
  `legal_consents`** — `ON DELETE SET NULL` against a table that is frozen by trigger. The three
  engines answered it three different ways, one of them by silently mutating a row the package
  promises is immutable.

- **The freeze guard had no SQLite arm at all**, so a published change description was editable and
  deletable there through any path that is not the model.

- **The MySQL proof trigger compared with `<=>`, which is collation-dependent**, so a change of case
  or accent alone on a frozen proof column went through.

- **Every raw statement named its table unprefixed**, so `php artisan migrate` aborted on any
  connection with a table prefix set.

- **The Art. 17 erasure re-linked rows belonging to several subject tokens in one pass**, chaining
  two strangers' ledgers together.

- **The activation lock was taken on a different cache store by the releaser than by the model**,
  under the same name — so the two never actually excluded each other.

- **`LegalDraftWriter::persist()`'s recovery from a concurrent insert was unreachable on
  PostgreSQL.** A failed statement there aborts the whole open transaction, so the read that
  recovers could not run inside one. The insert is confined to a savepoint now.

- **`ReConsentForm::submit()` did not clear the ticked boxes after a successful round**, so a tick
  from an earlier round silently accepted a LATER version of the document.

- **Three shipped WireKit controls sent an uncompiled Blade directive to the browser.** A directive
  inside a component tag attribute is never compiled, so `wire:click="releaseAll(@js($key))"` was
  delivered verbatim for every key, with no console error and no log line. One of the three is the
  Art. 7(3) withdrawal.

- **`ConsentFake` was more forgiving than the real manager under `Model::shouldBeStrict()`**, so a
  green test in a consuming application hid the exact 500 production would produce. It now hydrates
  the same attribute set, and the contract names that set.

- **`ConsentPresenter` selected documents without their primary key**, so the `document_url` seam
  threw a `UrlGenerationException` on two of the three surfaces that use it, and it dropped the
  withdraw button after a major bump although the withdrawal still worked. The registration
  checklist had the same omission.

- **`hasCurrent()` cost two queries per document key with no memo**, which made the public trait
  method an N+1 by design. It now reads the document from the enforceable-document cache and the
  ledger through the gate's key filter — and a contract arm holds it against `outstandingFor()`
  across four states, because the two must never disagree about one subject.

- **The ledger walk's keyset seek had no index to seek on.** Measured on PostgreSQL 18.4 over 100
  chained subjects: with only the single-column index the planner fell back to an incremental sort
  and re-read each subject's chain from the start on every page — cost that scales with one
  person's history, not with the page. The composite `(subject_token, id)` replaces it; on MySQL
  the swap is a no-op, because InnoDB appends the primary key to every secondary index anyway.

- **`legal-consent:prune`'s correlated subquery named its table unprefixed**, so the sweep broke on
  any connection with a table prefix. It is expressed through the query builder now, which
  prefixes the alias and the correlated columns itself.

- **`legal-consent:dispatch-notices --dry-run` hydrated the whole affected population to count it.**
  It counts in the database now — and stops reporting subjects as "already proofed" when the only
  thing wrong with them is that their `subject_type` no longer resolves to a model.

### Security

- **The JSON API's shipped default middleware carried no throttle**, so four unauthenticated write
  endpoints pointed at an append-only ledger with nothing in front of them.

- **Four public Livewire properties were client input steering an unforgeable record.**
  `ConsentSettings::$locale` let the client choose which language version of a document was written
  into the ledger as the proof; `LegalTextEditor::$key` and `$locale` let an editor mounted on one
  draft save, translate and human-approve a different one; `AnnouncesStatus::$status` let the client
  put words into the region a screen reader announces. All are `#[Locked]`, and a reflection ratchet
  now requires every public property to be classified.

- **`ReConsentForm::isSameOrigin()` judged the URL before removing the tab, newline and carriage
  return a browser strips out of a path.** `/<TAB>/evil.example` passed as same-origin and resolves
  to another host once the browser is done with it. The withdraw controller followed the `Referer`
  header with no check at all; it now returns only to its own origin.

- **`LegalTextManager::releaseAll()` trusted its action argument**, so an unknown key reached the
  source factory as an uncaught exception — a 500 on an admin screen where the rest of the package
  answers 404.

- **A partially specified `markdown` config block fell through to CommonMark's own defaults**,
  `html_input=allow` and `allow_unsafe_links=true`, which changes what is rendered into the frozen
  proof text. The package defaults now merge per key.

## [0.18.0] - 2026-08-26

### Changed

- **A subject can now be keyed by a UUID or a ULID, not only by an auto-increment id.**
  `subject_id` on `legal_consents` and `legal_notices` was an integer column, and there was no seam
  an application could bend to fit: no config key, no cast, no overridable attribute. An
  application whose users carry UUID keys — Laravel's own `HasUuids` shape — was answered by
  PostgreSQL with `invalid input syntax for type bigint` and by MySQL with `Data truncated`, on the
  first read of every consent path, so registration, re-consent, withdrawal and notice delivery all
  failed together.

  The column now holds 64 characters, which fits a UUID (36), a ULID (26) and an auto-increment id
  as its own decimal text, with room for a prefixed key. Existing installations are widened by a
  migration; **no stored row is rewritten and no proof needs re-chaining**, because the canonical
  proof form has always hashed the string cast of every field — an id that was a `bigint` and is
  now text produces the identical hash, on PostgreSQL and MySQL alike.

  The rollback is deliberately allowed to fail: once a subject with a UUID key has consented, no
  integer column can hold that proof, and quietly dropping it would destroy the evidence the ledger
  exists to keep.

  The optional v1 backfill changes with it. It used to skip any non-numeric `users.id` — while the
  column was an integer that check was the only thing standing between a UUID and PHP casting it to
  `0`. Keeping it would now silently drop exactly the installations this change is for, leaving a
  green backfill and an empty ledger, so it refuses only values with no lossless string form.

- **`Consent::forget($subject)` — Art. 17 erasure that leaves the proof and the chain intact.**
  The package described this step in two places and made it impossible in a third: clearing the
  subject columns is an `UPDATE`, and both ledgers refuse every `UPDATE`. There was no seam a
  consumer could reach for, so a deleted person's rows stayed for good with the ip address and user
  agent still in them — neither orphaned nor superseded, so the retention sweep never touched them.

  Each row is now deleted and written again without the columns that name the person
  (`subject_type`, `subject_id`, `ip_address`, `user_agent`, `request_id`), at its original id and
  inside one transaction. What proves the consent survives untouched, as does `subject_token` — the
  pseudonym that still ties the two ledgers together. Every rewritten row records
  `subject_erased_at`, because a lawful change to append-only evidence that leaves no trace is
  indistinguishable from the tampering the ledger exists to catch.

  **The chain is re-linked as part of the same operation, and it has to be.** The obvious version —
  rewrite the row carrying its old `prev_record_hash` — was measured and breaks the chain twice
  over: the erased columns are all inputs to the row hash, and a row's hash folds in its own link,
  so one correction changes the next one's input. Without the re-link, every lawful erasure would
  leave `legal-consent:verify-ledger` reporting tampering for good.

  Ids are reused rather than reassigned, which is load-bearing rather than tidy: the verifier flags
  an unchained row whose id is past the first chained row **in the whole table**, so rows
  re-inserted at fresh ids would each land past that watermark and be reported as direct database
  writes.

  The notice ledger is erased in step with a shorter column list — it has no `ip_address`,
  `user_agent` or `request_id`. `notice_body` deliberately **stays**: it looks like per-person data
  and is not, because the dispatch renders that proof once per version and serves the same text to
  everyone. Clearing it would destroy the durable-medium proof that makes a deemed acceptance
  binding and remove nothing about the person.

  `ConsentFake` gains `forget()` plus `assertForgotten()` / `assertNotForgotten()`, so a consuming
  application can prove its delete-account flow made the call without migrating these tables.

- **`legal-consent:prune` re-links the chain it breaks, instead of only reporting the break.**
  Measured before any of this existed: a chain of three verified intact, the sweep removed the two
  superseded rows and exited 0 with its usual success line, and the next `verify-ledger` reported a
  break — permanently, on a ledger nobody had tampered with. The previous release said so out loud;
  this one repairs it, because a lawful removal has to leave a verifiable ledger or the package
  trains its operators to ignore the one alarm it sells.

  A survivor whose predecessors are gone becomes its chain's new start; one whose mid-chain
  predecessor is gone points at whatever now precedes it. Only rows whose link actually moved are
  rewritten, ids are reused, and the repair runs after every chunk of both ledgers — a later chunk
  deleting from the same subject would otherwise break exactly what an earlier repair had fixed.
  The sweep says when it happened, and only then.

  The walk is shared with the Art. 17 erasure rather than written twice: two copies of something
  this subtle drift apart on the first change to either.

### Fixed

- **The bundled WireKit views name the color axis by its canonical name.** Five `alert` and
  `callout` tags set `variant=`, which WireKit carries only as a back-compat alias of `intent=`.
  Both render identically today, so nothing was visibly wrong — but the alias is being retired,
  and once the declaration falls away the prop lands in the attribute bag as inert HTML: the
  re-consent gate's warning callout and the deemed-acceptance objection window would render in the
  neutral default, with no error and nothing in the page to notice.

  Only the components that carry a color meaning change: `card`, `empty-state` and `tabs.list`
  keep `variant` as their *surface* axis and are untouched. If you have published these views, the
  same five lines are worth changing in your copy — a re-publish will bring them over anyway.

- **The bundled registration checkboxes mark the document link's language, and survive a failed
  submit.** Two gaps, both reported by an application that kept its own view rather than adopt
  these — which is the outcome a bundled view exists to prevent.

  The document link now carries `hreflang` from the item's own locale. A mandatory document
  published only in the default locale still binds, so it is shown in the language it exists in —
  the case `RegistrationChecklistItem` describes in its own docblock — and the link then points at
  a text in a different language than the page. Without the attribute neither a screen reader nor a
  translation service is told (WCAG 3.1.2, Language of Parts). It is omitted, not emptied, when an
  item carries no locale.

  The checkbox state is also restored from the visitor's own previous submit. Until now a mistyped
  e-mail wiped every consent already given and the visitor re-ticked the same boxes — which is how
  a consent screen stops being read. **This is not a pre-ticked box**: what Planet49 (C-673/17)
  forbids is a default set by the provider, and `old()` holds only what this visitor sent a moment
  ago. An unticked box is not submitted at all, so it carries no key and comes back empty; a first
  visit has no previous input and renders nothing checked. All three cases are held by tests, in
  both the plain and the WireKit view.

- **Ten shipped files pointed at test classes no consumer receives.** The test tree never ships and
  is `export-ignore`d from the dist, so a comment naming a test class is a pointer that resolves to
  nothing in an installed package — in `src/`, in two migrations, and in the upgrade guide. One of
  them had rotted further and named a class that no longer existed anywhere after a rename.

  Nothing secret was exposed — a reader simply had no way to follow the pointer. Each of those
  sentences now states the fact instead of naming the symbol.

- **`legal-consent:prune` says when a sweep has broken a tamper chain.** Measured: a chain of three
  verified intact, the sweep removed the two superseded rows and exited 0 with its usual success
  line, and the next `legal-consent:verify-ledger` reported a break — permanently, on a ledger
  nobody had tampered with. Nothing connected the two events.

  Removing those rows is correct: `DELETE` is the one mutation the ledger allows and retention is
  not optional. What was wrong is the silence. This command's own documentation calls it "the one
  scheduled task whose SILENCE is the failure", and an operator who cannot tell a lawful sweep from
  an attack stops reading the alarm. The line appears only when a chained row was actually removed,
  so an ordinary nightly sweep is unchanged.

  It does **not** repair the chain. Reconciling lawful removal with an append-only hash chain is a
  design question, not a bug fix: every proof field an erasure would clear is also an input to the
  chain hash, so removing the person and keeping a verifiable chain cannot both be done by clearing
  columns.

- **`legal-consent:publish --all --only-missing` tells a missing file from an unwritten draft.**
  Both raise the same `LegalDocumentNotFound`, so the gap-filler could only answer both the same
  way — and it answered "warn". For a draft that is right: a deploy line cannot make an editor
  write a legal text. For a markdown file that should be in the repository it is exactly wrong —
  nobody is going to write that one, and skipping it produces the empty legal page behind a green
  deploy this command exists to prevent.

  A source now says which it is. `AwaitsAuthoring` is a marker a source carries when its empty
  state means a person has not written yet; the shipped draft source declares it, and anything
  else counts as provisioned and still fails. Reading the configured name instead would have
  worked for the two drivers here and been wrong for the case the package is built around — a
  consumer's own editorial source, told that its normal empty state is a deployment fault.

  `--dry-run` makes the same distinction now, which it did not: it counted every textless source
  as a warning and exited 0, including under the bare `--all` where the run it previews fails. A
  preview that reports green for a run that cannot be green is worse than no preview.

- **Two shipped comments described a state no supported operation can reach.** `SubjectToken` said
  the pseudonym is what survives "after an Art. 17 erasure nulls subject_type/subject_id", and the
  retention sweep said that deleting a subject "orphans the record". Clearing those columns is an
  `UPDATE`, which both ledgers refuse at the model and, on PostgreSQL and MySQL, at a trigger; and
  deleting the subject's own row leaves the columns exactly as they were, so the sweep's `is null`
  arm is never reached that way.

  The consequence is worth stating plainly rather than quietly rewording the comments: a deleted
  person's consent rows are neither orphaned nor superseded — no newer
  row will ever arrive for them — so they are kept for good, with the ip address and user agent
  still in them. Both comments now say what is true today and name the open question instead of
  describing a capability that does not exist.

## [0.17.0] - 2026-08-23

**A minor bump that carries one breaking change**, which SemVer `0.y.z` allows and `UPGRADE.md` has
said from its first line: `ConsentManager` gains `requestConfirmation()` and `confirm()`, so a
custom implementation of the interface no longer satisfies it. Nothing else removes or renames
anything — but `ui.variant` defaults to `auto`, so an application with WireKit installed will *look*
different without having changed a line. Both are written up in `UPGRADE.md`.

### Added

- **Double opt-in is provable from the ledger alone.** `ConsentAction` gains `optin_requested` and
  `confirmed`, `ConsentMethod` gains `double_opt_in`, and the manager gains
  `requestConfirmation()` and `confirm()`. Until now both halves could only be written as
  `granted`, so two rows with different timestamps were all that was left and whoever had to prove
  which one was the confirmation could only assert that the second one was — on the question that
  gets asked most often, because for advertising e-mail the confirmed double opt-in is the German
  benchmark (§ 7 Abs. 2 UWG with Art. 7 DSGVO) and the burden of proof is the controller's.

  **The unconfirmed row is not a consent**, and that is the decision the whole design turns on. It
  does not raise `accepted_major`, `hasCurrent()` stays false, and nothing about it can gate — a
  voluntary consent may never gate at all (Art. 7(4)). The alternative —
  a consent that lapses if unconfirmed — would have the ledger assert, for the whole unconfirmed
  window, a consent that never existed. `statusFor()` gains `pending_confirmation` for that middle
  state, which is otherwise invisible: entered but unconfirmed folds to the same zero as never
  entered, so a screen would invite the subject to enter themselves a second time and supersede
  the link already in their inbox. All four bundled settings views show it instead.

  A request neither grants nor ends anything, so the gate's fold treats it as **neutral**, the way
  it already treats an objection: re-declaring an interest in something already held must not
  silently drop it.

  `ConsentConfirmationRequested` is a separate event on purpose — `ConsentRecorded` is what a
  consuming application provisions on, and letting the request fall through to it would be the
  silent version of the whole problem. Sending the mail stays the application's job; this is the
  seam.

  A confirmation is refused with `NotConfirmableException` when there is no pending request (a
  second click on the same link included), when `double_opt_in.confirm_within` has elapsed, or
  when a new **major** was published in between. The `reason` is a field rather than a phrase in
  the message, because those three need different copy.

- **`registration.without_form_fields` — the no-form warning can now be a refusal.** Since 0.16.0
  the recorder logs when it writes a mandatory consent from a request that carries no
  `legal_<key>` field, which is what an external-provider sign-in looks like: `Registered` fires,
  no form ran, and a row asserting that a human acted is written anyway — into a table nothing can
  correct afterwards.

  `refuse` raises `UnevidencedConsentException` and records **nothing**. The recorder now resolves
  every document before its first write, so a registration keeps all of its consents or none; a
  partial ledger is the one outcome an append-only table cannot recover from.

  The default stays `warn`, and that asymmetry is the decision rather than caution: the check can
  only look for the field name `RegistrationRules` generates, so an application with its own
  registration form, naming its fields differently, is correct and carries no `legal_terms` — under
  a refusing default it would get failed registrations on the one path every current consumer uses.
  An unrecognized value means `warn`, and `legal-consent:doctor` reports it, because a fallback
  that is silent leaves someone who typo'd `refuse` believing they are refusing.

- **A withdrawal route the settings stub can actually post to.** `routes.web` (off by default)
  registers one session-backed endpoint, `POST {web_prefix}/consent/withdraw`, behind `['web',
  'auth']`. It withdraws and redirects **back** with a flashed `legal-consent.status`.

  The stub shipped a withdraw button whose action was `$consent['withdraw_url'] ?? '#'`, and
  `withdraw_url` had **no producer anywhere in the package** — one occurrence in the whole tree,
  that line. So the fallback always won: the button looked like a working control and did nothing,
  under a comment promising Art. 7(3). The stub cannot call a Livewire action (framework-agnostic
  is the point of it), and the JSON API is off by default, has neither session nor CSRF, and
  answers `204` rather than redirecting.

  `ConsentPresenter` now fills `withdraw_url` — only for a withdrawable consent the subject
  actually holds, and only while the route is registered. With it off the stub renders **no**
  withdraw form rather than a dead one. Pointing the key at your own route still works.

  The route is **always allowlisted** by `EnsureLegalConsent`, like `logout`: a subject held at
  the re-consent gate can still withdraw a voluntary consent, because reaching that right only
  after accepting something new is the coupling Art. 7(4) prohibits.

- **`legal-consent.ui.variant` — the package now picks its own view set.** Every screen ships
  twice, plain and WireKit-native, and until now the WireKit set was reachable ONLY by publishing
  `--tag=legal-consent-wirekit`. Nothing said so: an unstyled view renders, so no test goes red, no
  exception is raised and nothing is logged. A WireKit application therefore served raw HTML on its
  consent screens — the re-consent gate among them, the one screen a subject cannot get past — and
  the only way to notice was to look.

  The default `auto` serves the WireKit set when `pushery/wirekit` is installed at
  **≥ 2.26.0**, and the plain set otherwise. `plain` and `wirekit` pin the choice. A view published
  into `resources/views/vendor/legal-consent` still wins over both.

  The version floor is part of the automatic choice rather than an afterthought: a Blade component
  tag compiles unconditionally, so serving views that name a component the installed WireKit does
  not have would replace a silent styling problem with a hard exception — on the gate, at the
  moment a legal change lands. Below the floor the plain set stays, and `legal-consent:doctor`
  now reports that state, along with an unrecognized `variant` value.

- **The consent settings screen has an empty state.** All three views rendered their three
  headings unconditionally, so a group with no entries was a heading over nothing. That is not the
  edge case it looks like: `ConsentPresenter` reads the `legal_documents` table rather than the
  Markdown sources, and a freshly installed package has nothing there until `legal-consent:publish`
  runs — so an all-empty screen is the SHIPPING state, what every consumer meets between
  `composer require` and their first publish.

  A group with no entries now names itself (`contracts_empty`, `acknowledgements_empty`,
  `consents_empty`) and keeps its heading, because the separation of the three legal kinds is the
  point of the screen. When all three are empty the headings give way to one sentence
  (`nothing_published`), since three sentences over nothing say less than one. All four keys ship
  in every one of the seven locales.

### Fixed

- **A failed registration no longer leaves half a ledger behind.** Separating resolution from
  writing (so `refuse` above can be honest) closed a second partial-write path as a side effect:
  `accept()` used to run inside the resolution loop, so a registry whose first key resolved and
  whose second did not left the first key's proof row behind and then failed the registration. The
  application saw an exception, the subject saw an error, and a row stayed in the append-only
  ledger for an account that was never created.

- **The WireKit settings stub withdrew through `wire:click`, on a page with no Livewire component
  behind it.** It is the twin of the *framework-agnostic* stub, not of the Livewire view, and the
  directive had been copied from the latter. On an ordinary page it is inert: the confirmation
  dialog opens, the button is pressed, and nothing at all happens — no error, no log entry, no
  failing test. It now posts a real form, submitted from inside the alert-dialog by the button's
  `form` attribute, so the irreversible action keeps its confirmation.

- **The registration checkbox stubs now take the input name from the checklist item instead of
  building it themselves.** `RegistrationChecklistItem::field()` exists so a consumer does not have
  to guess the convention: a document control is `legal_{key}`, and an ATTESTATION — today the
  Art. 8 age gate, which is about the person and has no document — is named by its key alone. Both
  shipped views built `legal_{key}` in the template, so with the age gate on the form rendered a
  required `legal_age_confirmed` while `RegistrationRules` demanded `age_confirmed`. The visitor
  could tick the box and never complete the registration, and the error pointed at a field that
  was not on the page.

  Both views now read `field` from the item. A hand-built `$documents` list in the documented
  minimal shape still works unchanged — that shape lists documents only, and a document *is*
  `legal_{key}`.

- **The WireKit checkbox variant renders the accept-time guard field, like the plain stub already
  did.** Publishing the themed variant silently dropped the opt-in `{field}_hash` input, so a
  consumer who themed the form got the path without the guard: a version released between page
  load and submit was frozen unseen instead of raising a 409.

  Both halves are now bound to `RegistrationRules::required()` in both directions — no rule without
  a control, no control without a rule.

## [0.16.1] - 2026-08-21

**Two fixes, both in places where nothing went red.** A consumer who declines this package's tables
with `ignoreMigrations()` was still getting three scheduled commands a night against relations that
do not exist; and the two publishable settings stubs never rendered the document link the presenter
has carried since 0.13.0, so a screen built from a stub left the title as plain text.

Nothing here is breaking, and no configuration changes.

### Fixed

- **The two publishable settings stubs now link the document, like the component views already
  did.** `ConsentPresenter::settingsFor()` has carried a `url` key since 0.13.0, and both Livewire
  views render it — but the stubs a consumer publishes and styles did not, and their header
  comments documented a data contract short of the key, so nobody reading them would have looked
  for it.

  Where the host configured `legal-consent.document_url` the title is now a link in both stubs;
  where it is not, it stays plain text with no empty `href`. A settings screen on which the
  document being withdrawn cannot be read is silent exactly where Art. 7(3) assumes the subject
  knows what they are deciding about.

  Both stub headers now state all seven keys, that `outstanding` is always false for a consent
  (demanding a voluntary one would be Art. 7(4)) — and, in the framework-agnostic stub, that its
  withdraw form's `withdraw_url` is **not** supplied by the package and must be pointed at your own
  route. As shipped that button submitted to `#`.

- **A consumer that declines the package's tables no longer gets three failing scheduled commands a
  night.** `ignoreMigrations()` and the three `schedule.*` config flags answered different
  questions and nothing connected them: the config flags say whether you WANT a sweep, while
  `$runsMigrations` says whether it CAN run here at all. The flag was read in exactly one place —
  where the migrations are loaded — so `dispatch-notices`, `close-objection-windows` and `prune`
  were registered regardless, then ran every night against relations that do not exist. With
  schedule monitoring that is one tracker entry per run, indefinitely.

  For this package it is worse than noise: `dispatch-notices` sends overdue re-consent notices, and
  their absence is legally relevant. A sweep that is permanently red is where a real failure stops
  being visible.

  The registration is now gated on `self::$runsMigrations`, read at boot rather than inside the
  closure, so nothing is registered that could only fail later. No database access is added at boot,
  and an installation that keeps the tables is unaffected.

## [0.16.0] - 2026-08-20

**The settings screen now distinguishes "you never accepted this" from "a new version is waiting
for you"** — the two positions that looked identical on the one screen where the subject could
still act voluntarily, before the gate compels them. Around that: the registration listener says
when it records a consent no form ever validated, the tamper-evidence chain refuses a value it
cannot hash instead of folding it onto the empty string, and the README badge row follows the
fleet canon.

Nothing here changes an existing hash or an existing consent row. One behavior changes for code
that hands the chain an Eloquent model instead of a database row — see `UPGRADE.md`.

### Added

- **The settings screen now says which rows are asking for something.** A row the subject has not
  accepted looked identical whether nothing was pending or a new major version was waiting for
  them — and only the second one ends at a gate that compels. The screen where it could have been
  done voluntarily was the one that did not say so.

  Each row of `ConsentPresenter::settingsFor()` carries `outstanding`, computed exactly as
  `Consent::statusFor()` computes it, so the screen and the status map cannot disagree. A
  voluntary consent is never outstanding however long it goes ungiven — demanding one would be
  Art. 7(4). All four shipped views render it as *Action required*, translated in every locale.

  Additive: a new key breaks no consumer that does not read it.

- **The registration listener now says when it records a consent no form ever validated.** Way B
  fires on the standard `Registered` event. A contract or an acknowledgement is accepted there
  unconditionally — correct while a form ran, because `RegistrationRules` made the box required and
  validation already happened. Sign people in through an external provider and no form runs, so the
  row whose entire purpose is to prove a human acted gets written without one having.

  Recording a mandatory document whose `legal_<key>` field is **absent from the request** now logs a
  warning naming the keys, the subject type and the method, plus what to do instead.

  That is an observation about the request rather than a guess about your application: the input
  either carried the field or it did not. Asking the router whether a registration form exists
  cannot be made reliable, because an application may name that route anything.

  It warns and still records. Refusing would break every application whose form names the fields
  differently — that is a decision about your data, so the package reports and leaves it to you.

### Documentation

- **The README badge row follows the fleet canon: identity first, all of it read from Packagist,
  then what the gate enforces.** The license badge already resolved from Packagist rather than
  being hardcoded — the drift that started the fleet-wide review — but the row was single-line and
  carried no test, coverage or type-coverage badge at all, and the license sat in the middle of the
  quality badges instead of closing the identity row.

  Added: Pest 5, coverage 100%, type coverage 100%, and *tested on PostgreSQL + MySQL*. No Livewire
  badge — it is a `require-dev` dependency here, and badging it would tell a reader that installing
  this package pulls Livewire into their application.

  **No mutation badge, deliberately.** A static badge may state exactly what the gate enforces and
  no more; the enforced floor is `--min=67` over Unit and Feature only. Next to two 100% badges that
  reads worse than the package is, and raising the floor is real work with a real proof behind it
  rather than a number edited into a README.

  `ReadmeBadgeClaimTest` now holds the one thing that can silently stop being true: a percentage on
  the page against the `--min=` the composer script enforces.

### Fixed

- **The tamper-evidence chain no longer folds a value it cannot hash onto the empty string.**
  `LedgerHashChain` serializes each proof field as `N` for null, else `S<byte-length>:<value>`, and
  the class promised that two distinct rows always produce distinct canonical strings. That held
  only for values with a lossless string form. An array, an object and a bool `false` all cast to
  `''` — which is itself a legitimate value of `source` — so four different rows shared one hash.

  The point where this becomes concrete is an **Eloquent model**. `hashRow()` accepts any object,
  and `LegalConsent` casts `document_type`, `action`, `method` and `accepted_at` to enums and a
  date object. Hashing a model therefore left four of the eighteen proof fields empty — including
  which document, which act and when — producing a link the verifier, reading the same row raw,
  can never reproduce. `legal-consent:verify-ledger` would later report tampering on rows nobody
  touched.

  Such a value is now refused with `UnhashableProofFieldException` naming the field and the type.
  Encoding it distinctly was the other option and is the worse half: it keeps the mistake silent
  and still hashes the model differently from the row.

  **No existing hash changes, and that is the acceptance criterion rather than a hope.** Null,
  string, int and float encode byte-for-byte as they always did, pinned against hashes measured
  before the change. Both shipped call sites pass raw database rows, so nothing shipped was ever
  affected — what was missing is the guard for the obvious override, since `latestChainedRow()`
  is `protected` and an application returning a model from it would break every chain in its own
  system, silently.

## [0.15.0] - 2026-08-20

**An application that signs people in through an external provider can now record consent
truthfully.** Until this release the method enum had no case for the place a first acceptance
actually happens without a registration form, so the ledger had to assert either a form that does
not exist or a re-consent that never happened. Around that: the settings screen can finally give a
consent back, not only take it away; the bulk publish gained the gap-filler a deploy line should
use; and your own tests get a real double.

Nothing here is breaking. The manifest now names `laravel/framework` instead of twelve
`illuminate/*` splits, which resolves to the identical dependency graph — see below.

### Added

- **`ConsentMethod::FirstUseGate` — the capture point for an application with no registration
  form.** Sign-in through an external provider leaves nowhere to put a checkbox, so the first
  acceptance happens in an interstitial shown after authentication and before first use. The enum
  had no case for it.

  That was not a gap but a **false statement**, in the one artifact whose entire purpose is to be
  true. The two available answers were `registration_checkbox`, which asserts a form that does not
  exist, and `re_consent_gate`, which asserts an acceptance *after a document changed* that never
  happened. Under an Art. 15 request the second one renders as a re-consent nobody was ever asked
  for — and the ledger is append-only by design, so it cannot be corrected afterwards.

  **It names the moment, not the mechanism.** OAuth, SSO, an invitation link and a magic link all
  capture at the same point, so one case covers all of them; a case called `oauth_consent` would
  have needed a sibling on the next sign-in route, and every sibling is permanent once it is in a
  stored column.

  `ReConsentForm` already accepted a `method` at mount, so no new seam was needed — pass
  `ConsentMethod::FirstUseGate` and the ledger records the truth.

- **The first-use gate honors `routes.return_to_intended`, exactly like the re-consent gate.** Both
  interrupt a navigation: the subject was going somewhere and was stopped on the way. Restricting
  the return to one of them would have silently dropped the intended destination for every
  application without a registration form. A settings embed is deliberately excluded and does not
  redirect at all — nobody was on their way anywhere when they opened their own settings page.

- **`ConsentSettings` can now GIVE a voluntary consent, not only take one back.** The screen offered
  withdrawal, objection and termination — and no way to grant. A subject who withdrew, or who never
  ticked the box at registration, had no way back; an application with no registration form had no
  way to give one at all. A withdrawal screen with no counterpart is a screen without its subject.

  ```blade
  <livewire:legal-consent.consent-settings :allow-grant="true" />
  ```

  **It is off by default, unlike `allowObjection` and `allowTermination`, and that asymmetry is the
  decision.** Granting is the only direction here that WRITES an assertion that the subject agreed;
  the other three remove or contest one. Every public method of an embedded Livewire component is a
  reachable endpoint whether or not the template renders a control — so switching this on by default
  would have added an endpoint that creates a proof row saying "they agreed" to every existing
  installation, without anyone asking. For a package whose entire product is proof, that is asked
  for rather than assumed.

  **It refuses anything that is not a voluntary consent**, and the refusal is the point rather than
  a safety net. A contract or an acknowledgement is accepted where its full text is presented — a
  registration form, the re-consent gate, a first-use interstitial — because the acceptance has to
  be informed (Art. 7(1)), and a toggle beside a title is not a presentation of a contract. The new
  `NotGrantableException` carries that reason and answers 404 like its siblings.

  Both shipped views render the control opposite the withdraw button, on the same row and mutually
  exclusive with it. The WireKit variant deliberately does **not** put it behind a confirmation
  dialog: giving is reversible in one click on that very screen, so a confirmation there would put
  friction on the harmless direction and none on the irreversible one.

- **`legal-consent:publish --all --only-missing` — the gap-filler for a deploy script.** It
  publishes only the combinations that have no active version and never reads the source of one
  that does, so it cannot classify a change at all.

  `--all` is idempotent for *unchanged* sources, and that is what made it safe to put in a deploy
  line. Once a source has drifted the second run is no longer a no-op — it is a publication, and it
  carries whatever mode stands on that line. In practice that is `--editorial`, because the first
  run legitimately is editorial. So an edited legal text would be filed as the one classification
  that notifies nobody, chosen by a script rather than by a person.

  Measured, because the hazard is narrower than it first looks: editing the text *without* bumping
  its version is already refused (`already exists with different content — bump the version before
  publishing`). It is the author who edits and bumps — which is what an author does when changing a
  legal text — who reaches the silent path. Both halves have a test.

  Two behaviors follow from the same idea. A source with **no text yet** is named and skipped, and
  the run stays green — under the bare `--all` it is still a failure. A gap-filler runs from a
  deploy, where an unwritten legal text is the normal state of an installation whose editors have
  not written it, not something anyone at that console can fix. It is *named*, never silent: a count
  alone would let a document sit unpublished for months behind a green deploy. An unexpected source
  error stays a failure in both modes — "no text yet" is a state, a broken driver is a defect.

- **`legal-consent:publish --dry-run`** on a single document and on `--all`. It resolves every
  source and reports what a run would do, writing nothing: which combination would be published as
  a first version, which would replace an active version because the source has drifted, which has
  no text, and which cannot be read at all. Resolving rather than counting is the point — a version
  that only counted combinations would report the same number for a drifted document and an
  unchanged one, and a missing Markdown file would surface during the deploy that needed it instead
  of in a command someone ran on purpose.

  The resolution runs through `LegalDocumentPublisher::preview()`, so a dry run reads exactly the
  source the real publish would. A caller resolving its own source factory could answer from
  somewhere else, and a dry run whose answer comes from elsewhere is worse than none.

- **`Consent::fake()` — an in-memory test double for your application's tests.** Nothing it does
  touches a database, so you can test your consent screens, your gate and your register form
  without migrating this package's tables into your test schema.

  It exists because this package's own suite could never notice the gap. Every test in here runs
  against a real schema, so the eleven-method `ConsentManager` interface is always satisfied by the
  real manager — while a consuming app had to either migrate the tables or hand-roll a stub of all
  eleven methods, and a hand-rolled stub silently rots the next time a method is added here.

  ```php
  $fake = Consent::fake();

  $this->post('/register', [...]);

  $fake->assertAccepted($user, 'terms');
  ```

  **The read defaults describe a fully-consented subject** — nothing outstanding, `hasCurrent()`
  true, empty status and history, nothing published. That direction is deliberate: a test about a
  checkout or a profile update must not start failing because a consent gate it never mentioned
  decided the subject owes a document. Declare what you care about with `owes()`, `publishes()`,
  `checklistIs()`, `statusIs()` or `historyIs()`.

  **Writes are recorded, never performed.** `record()`, `accept()`, `withdraw()`, `object()` and
  `terminate()` return an *unsaved* `LegalConsent` carrying the attributes they were called with, so
  calling code that reads the returned model keeps working while `$model->exists` stays `false` —
  the honest answer, since nothing was written. Code that persists or reloads it fails loudly rather
  than asserting against a row that never existed.

  Assertions: `assertRecorded()`, `assertNotRecorded()`, `assertAccepted()`, `assertWithdrawn()`,
  `assertNothingRecorded()`, `assertRecordedCount()`, and `recorded()` for anything else. A failure
  names what *was* recorded instead of leaving you to go and look.

  `assertAccepted()` matches `granted`, `acknowledged` **and** `re_accepted`, because which of the
  three the real manager writes depends on the document's type and on history — neither of which a
  consuming test has any reason to know. It deliberately does **not** match `deemed_accepted`:
  silence counting as acceptance is the § 308 Nr. 5 legal fiction, not an act of the subject, and
  "the user accepted" must never be satisfied by the user having said nothing.

### Changed

- **The `registration.listen_to_registered_event` default now says what it depends on.** No
  behavior changed; the shipped config block and the documentation now name the assumption that
  makes it safe.

  It is on by default, and that is correct **because a registration form validated the tick before
  the event fired**. The recorder checks the submitted field for a *consent* document and skips the
  key when it is absent — but for a *contract* or an *acknowledgement* it does not. Those are
  mandatory, `RegistrationRules` makes them required, and re-checking would be a second truth about
  the same thing, so the recorder accepts them unconditionally and relies on the form.

  Sign people in through an external provider and there is no form. The callback carries no such
  fields, nothing validated the tick, and nothing notices: the first callback writes an acceptance
  row for every mandatory document **without a human having done anything** — in the one table
  whose entire purpose is to prove that a human did.

  A default whose safety depends on the sign-in route should say so. Now it does, in both places a
  reader would look.

- **The composer manifest now requires `laravel/framework` instead of twelve `illuminate/*`
  split packages.** Nothing about how you install or use the package changes — every Laravel
  application already has the framework — but the manifest now states what was true all along.

  The old manifest promised a framework-free install and did not keep it. Shipped code calls
  fifteen helpers that only `Illuminate\Foundation\helpers.php` defines — `config()`, `app()`,
  `trans()`, `__()`, `view()`, `request()`, `route()`, `auth()`, `event()`, `url()`, `now()`,
  `response()`, `session()`, `abort_unless()` and `redirect()` — across 185 call sites (measured 2026-08-19), and no
  split package provides a single one of them. An install without the framework resolved fine and
  then fatalled at the first of those calls. Nobody saw it because `orchestra/testbench` pulls the
  whole framework into the vendor tree, so locally and in CI every helper exists.

  Rewriting all 185 sites was the alternative, and it was rejected: it replaces the idiomatic
  Laravel form with injected `Repository`/`Translator`/`Dispatcher` instances, and for `view()`,
  `response()`, `redirect()`, `route()`, `url()`, `session()`, `auth()` and `request()` there is
  no replacement that does not declare the corresponding component anyway. This package is for
  Laravel applications by construction — Eloquent models, migrations, HTTP routes, middleware,
  Blade views, Livewire components — so the manifest was made to match the code.

  `laravel/framework` `replace`s every `illuminate/*` split at the same version, so the resolved
  dependency graph is identical and no lock file moves.

### Removed

- **`LeanDependencyContractTest` and `DeclaredDependencyContractTest` are gone**, replaced by
  `FrameworkDependencyContractTest`. Both existed to hold a promise the package no longer makes.
  The replacement keeps the half that still earns its place: every `Illuminate\…` class shipped
  code imports must resolve to a file inside `laravel/framework`, so a class arriving from some
  other vendor — which would resolve locally and fatal on a consumer's install — is still caught.

## [0.14.0] - 2026-08-18

**MariaDB was supported for one release and is refused again.** That withdrawal is the breaking
change here — read `UPGRADE.md` before upgrading if you installed 0.13.0 on it. Everything else is
a report that fires before a deploy does.

### Added

- **`legal-consent:doctor` now reports a config value that `php artisan config:cache` cannot
  serialize.** Two keys accept a closure — `gate.subject_filter` and `document_url` — and a closure
  in either one makes `config:cache` abort the whole cache with a `LogicException`.

  The failure was distributed in the worst possible way: locally nothing caches, so it runs; the
  package's own suite passes closures on purpose, so it runs; the first sight of it is a deploy,
  after the merge and after a green pipeline. Measured on a real installation, where the deploy
  stopped on `legal-consent.gate.subject_filter`.

  `doctor` now names the offending keys and points at the invokable class-string form, which both
  keys resolve from the container. It is a report, never a failure — a closure is entirely valid
  until someone caches.

- **Both config blocks now lead with the cacheable form.** The class-string is the copyable
  example and the closure is the footnote, which is the way round they should always have been:
  a reader copies the example, not the warning under it.

- **`AffectedSubjectResolver::chunkSize()`** — the audience page size is now a protected seam
  instead of a private constant, alongside the `keysetSeekDriver()` seam already there. Production
  behavior is unchanged: it still returns 500.

  It exists so the paging can be proven where it actually runs. The resolver picks its keyset-seek
  shape per engine — PostgreSQL and SQLite take the sargable ROW-VALUE tuple, every other driver
  the portable OR/tie-break form — but the page boundary was only ever crossed on SQLite, once with
  the driver name forced through the other seam. That proves the SQL shape and nothing about the
  engine it was written for: whether a seek agrees with its sort is a question only a real server
  answers, because both sides read the same collation. The PostgreSQL, MySQL and MariaDB suites now
  each cross the boundary on the real server, in both the gating (`GROUP BY … HAVING`) and the
  info-only query shape, over a fixture whose ids deliberately run against the sort order.

  Reaching that boundary at the production value costs 501 rows per case on three servers, which is
  why those tests did not exist. With the seam it costs six.

### Removed

- **⚠️ MariaDB is no longer supported.** 0.13.0 added it; this withdraws it, and that is a breaking
  change for anyone who installed 0.13.0 on that engine — see `UPGRADE.md` before upgrading.

  It should not have shipped. This package proves itself against the engines it targets — SQLite,
  PostgreSQL and MySQL 8.4 LTS — by re-running its whole database suite against real servers, and
  MariaDB was never in that set. It entered as the repair of a side effect rather than as a
  decision: 0.10.0's proof-column guard named the drivers it could protect, MariaDB fell outside
  because Laravel carries `mariadb` as its own driver name, and the route taken was to support the
  engine instead of to keep refusing it.

  `ProofColumnGuard::assertSupportedEngine()` refuses the driver again, so a fresh install stops at
  the proof-column migration with a named exception. The engine-specific install arms are gone —
  proof columns, the append-only triggers on `legal_consents` and `legal_notices`, and the
  change-set freeze guard. The dedicated MariaDB test suite and its `composer test:mariadb` script
  are gone with them.

  **The DROP paths still name `mariadb`, deliberately.** 0.13.0 did install those triggers, and a
  database carrying them has to be able to shed them; a `DROP TRIGGER IF EXISTS` that matches
  nothing costs nothing elsewhere.

  **MariaDB is still named where it matters — as MySQL's impostor.** It reports e.g.
  `11.4.4-MariaDB`, which clears an 8.4 floor numerically, so the harness and the CI-lane pin keep
  asserting engine identity from the server's own banner. Pointing the MySQL suite at a MariaDB
  server stays a hard failure rather than a silent pass.

## [0.13.0] - 2026-08-17

### Added

- **`notice_mail`: the change notices become something a developer can activate.** There were five
  coarse switches and no seam at all for the declaring person, the template, the sender or the
  subject. Everything below is new, and everything except the shell is **inert until configured** —
  the notice body is hashed into an append-only proof row, so a seam that changed the mail unasked
  would move bytes nobody can correct afterwards.

  - **The package's own Markdown shell, and it is the one new default.** Until now a German § 126b
    declaration went out inside Laravel's global notification template, greeted with "Hello!",
    closed with "Regards," and explaining what to do "if you're having trouble clicking" — all
    resolved from the **consuming** application's translations, so a notice in one language arrived
    wrapped in another. `notice_mail.view => null` opts back out. It changes no byte of the proof
    body, because `->markdown()` sets the template and never touches the mail's lines.
  - **`identity`: who is declaring.** § 126b BGB wants "eine lesbare Erklärung, in der die Person
    des Erklärenden genannt ist", and the package named nobody — the declarant was whatever
    `config('app.name')` happened to be in a footer. Name yours and it is appended to the notice
    **and therefore to the proof row**, which is the point: a declaration that lived only in the
    template would be absent from the very row that exists to prove it. In a multi-tenant
    application bind `ResolvesNoticeIdentity` instead of using the static block — one global
    declarant names the wrong legal person in every tenant but one, and a wrong declarant is worse
    than none.
  - **`from`, `reply_to`, `subject_prefix`, `subject_effective_date`**, plus a package theme
    publishable under the new `legal-consent-mail` tag. The two subject switches are off by
    default because the subject is the first line of the hashed body.
  - **`notification.{mode}`** swaps a mode's notification for your own subclass. The three shipped
    notifications lost `final` and now extend a shared, non-final `ChangeNotification` with exactly
    three members a subclass must supply. A configured value that is not a `ChangeNotification` is
    ignored in favor of the shipped class instead of taking down a queued sweep with a `TypeError`
    after some subjects were already notified and their proof rows written.
  - **`shouldSend()` runs in the worker** — the only place a subject who agreed between the sweep
    and delivery can still be spared. It asks whether they hold this version's major, not whether
    the document is outstanding *now*: a re-consent notice is usually the advance announcement of a
    change that is not yet in force, so the second question would suppress every scheduled notice.
    Only the gating mode is skipped; an info-only or deemed-consent notice is owed regardless.
  - **`NoticeDispatching` and `NoticeDispatched`.** The package had no observability on the notice
    path at all: a sweep that mailed a hundred thousand people and one that mailed nobody looked
    identical from outside. `NoticeDispatching` carries the audience size and a `$cancel` flag that
    holds a version back **without stamping its watermark**, so the notice stays owed — it defers,
    it never waives.

- **MariaDB is supported again — measured on a real server, not waved through.** 0.10.0 made
  `ProofColumnGuard` refuse every engine outside `pgsql`/`mysql`/`sqlite`, and MariaDB fell outside
  it because Laravel carries `mariadb` as its own driver name: a MariaDB connection is never seen as
  `mysql`. An audit recommended simply adding it to the allowlist, on the good argument that the
  MySQL trigger SQL is literally valid MariaDB — but that argument was reached by reading, and
  `ProofColumnGuard` is the guard the package's evidentiary weight rests on. A green run with no
  MariaDB server is indistinguishable from a green run with a broken trigger.

  So the measurement came first: a dedicated MariaDB suite re-runs the whole cross-engine set
  against a real server (`MARIADB_TEST_*`, floor 11.4 LTS), the identity check now recognizes MariaDB
  **positively** rather than only rejecting it as a MySQL impostor, and only then was the allowlist
  opened.

  **Opening the proof guard alone would not have been enough, and that is the finding the suite
  paid for.** Three more trigger families branched on `mysql` only — the append-only triggers on
  `legal_consents` and `legal_notices`, and the change-set freeze guard. A MariaDB installation
  would have passed the guard and received **none** of them: migrations green, immutability silently
  absent. Every one of those branches now names `mariadb`.

- **`legal-consent:publish --all`: the first publish a fresh installation never had.** After
  `migrate`, `legal_documents` is empty. `Consent::published()` returns `null` for every document,
  and the read path deliberately does not fall back to your source files — so every legal page
  built on it renders **empty**, with no error, no log and no warning. The install looked finished,
  the configuration was correct, the Markdown was sitting there, and the pages were shells. Of
  eleven commands, none could publish more than one key in one locale, and there was no seeder and
  no install step.

  `--all --editorial` freezes the whole configured matrix — every registered document in every
  configured locale. It is **idempotent**: text that is already the active version is returned
  untouched, so it belongs in a deploy script. That is where it matters most, because an
  application that gets cloned starts every CI database and every fresh staging box in the empty
  state, and the failure only shows when someone opens a legal page.

  A registered document with no source is **reported and exits non-zero**, never skipped — silently
  skipping it recreates the empty page the command exists to prevent. The run continues past it, so
  a registry of ten publishes the nine that work and names the one that does not.

- **`legal-consent:doctor` names the same gap at any time.** It now reports every registered
  document with no published version, and says which command fixes it. Exit code **0**: this is the
  state every fresh database is in, and a gate step that goes red there gets switched off — taking
  the genuine lost-key findings with it. The exit-code contract is now written down: non-zero for a
  lost key and for a contradictory configuration, zero for a stale key and an unpublished document.

- **`:allow-objection` and `:allow-termination` on the re-consent form.** 0.10.0 gave the settings
  screen these two flags because every public method of an embedded Livewire component is a
  reachable endpoint — deleting a control from a published view switches nothing off. The
  re-consent form carries the same public `object()` and `terminate()` and had no such switch, so a
  product with no answer to objection or termination could disable them on one screen and not on
  the other, and the documentation could only offer "then do not embed it, build your own form".

  Both default to `true`, both are `#[Locked]` (a switch the browser can flip back is not a
  switch), and a disabled action answers `404` rather than `403` — "you may not" confirms it
  exists. This is a product decision, not a security boundary: the manager already refuses a
  transition the document's class cannot carry, and that is unchanged.

- **`ask_at_registration`: a document can bind without being asked at sign-up.** Every registered
  document that asks something appears on the registration form, and there was no way to say
  otherwise. A host that acknowledges a document later, in-app, had to filter the rules, the
  messages and the checklist by hand — and hope the recorder agreed, which it did not: a mandatory
  document is recorded regardless of what the form submitted, so the ledger got proof of an
  acceptance nobody was asked for.

  Set `'ask_at_registration' => false` on a registry entry and the rules, the checklist and the
  recorder drop it **together**. Nothing else changes: a mandatory document still gates, so the
  subject meets it at the re-consent screen instead. The flag moves *when* it is asked, never
  *whether*.

  **It is not the right tool for an Impressum or a cookie policy** — those want
  `legal_basis => 'informational'`, which takes the page out of the gate and the notice sweeps as
  well. Classifying a publication duty as an `acknowledgement` produces a record asserting a
  consent that does not exist in law, and the flag would only hide half of that.

- **`document_url`: one seam that tells every consent surface where the document is readable.** The
  package stores and freezes legal texts but does not own the pages that render them, so until now
  each surface showed a title as dead text and left the link to the host. That was not cosmetic —
  it was the reason the shipped UI could not be adopted whole. Configure a resolver
  `fn (LegalDocument $document): ?string` (or an invokable class-string, which survives
  `config:cache`) and **all three** surfaces link the full text:

  - **The registration checkboxes.** The shipped stubs have documented a `url` key since they were
    written, and nothing ever filled it — a form built from `->toArray()` rendered an empty `href`.
    `RegistrationChecklistItem` now carries `url`.
  - **"Your consents".** `ConsentPresenter::settingsFor()` adds `url` per row. Deciding to withdraw
    a consent without being able to re-read what was consented to is what Art. 7(3) does not want.
  - **The re-consent gate**, where it weighs most: there the subject cannot continue until they
    agree, and the view rendered the acceptance sentence as a plain label with nothing to open
    (Art. 7(2), recital 42).

  The URL is resolved from the **document**, so the link carries that item's locale rather than the
  page's — the distinction the checklist docblock has always insisted on, now made by the package
  instead of by every consumer. Left unset, everything renders exactly as before; a misconfigured
  resolver yields no link rather than a broken one, because an empty `href` navigates to the current
  page and reads as "the document is here".

  It is a **top-level** config key. `mergeConfigFrom()` merges one level deep, so a key added inside
  an already-published block is absent at runtime for every installation that published the file.

### Changed

- **The example `impressum` document key is now `imprint`.** It was the only German key in an
  otherwise English catalog, and `lang/*/titles.php` had already headed that page `imprint` — so the
  shipped config and the shipped translations disagreed with each other. A consumer whose directory
  is called `imprint` had to write a permanent exemption into any check comparing their config
  against the package default, with "it is called something else here" as the reason, and an
  exemption whose reason is a naming collision reads like backlog forever. Two consumers had already
  written that exemption, with two different and equally inaccurate explanations.

  The registry is app-owned and the merge is flat, so an installation that published the config is
  unaffected. See UPGRADE.md for the one group this touches.

- **`league/commonmark` now requires `^2.9` instead of `^2.7`.** Six advisories — four of them
  HIGH — are patched in 2.9.0, and several are squarely in this package's threat model: a
  quadratic-time denial of service on crafted Markdown, and a `DisallowedRawHtml` bypass. The old
  range named 2.7.0 as an acceptable floor while every one of those was open in it.

  Stated plainly, because the honest version is less alarming than the change looks: **nobody was
  exposed through a default install.** Composer refuses to load an advisory-affected version at
  all (`audit.block-insecure`, on by default), so `^2.7` already resolved to 2.9.0 in practice —
  verified by resolving the old range at its floor, which returned 2.9.0 and named the eight
  advisories it had skipped. This closes the gap between what the package *declares* and what the
  tooling *enforces*, for the consumer who turns that setting off or installs with an older
  Composer. No API changes, and no action needed for anyone already on 2.9 or 2.10.

- **Draft pull requests no longer start the CI gate.** A draft is unfinished work by definition,
  and it still pushes; gating it spends one of the queue's two slots on a verdict nobody is
  waiting for. The pull-request arm of the gate now excludes drafts. Ready pull requests gate
  exactly as before, and so do pushes to the integration branches and manual runs. Marking a draft
  ready for review arrives as a different event, so the gate returns on the next push to that
  pull request.

### Fixed

- **An info-only change had no advance-notice check at all, and four `notice_periods` keys were
  read by nothing.** The publish-time branch tested `$mode->gates()`, which is true for active
  re-consent only — so an info-only change hit neither branch, while `NoticeMode`'s own
  documentation assigns P2B, DSA and EECC to precisely that mode. A P2B change published with three
  days' notice went through without a word, and Art. 3(3) of Reg. (EU) 2019/1150 makes a change
  implemented on too short a standstill **void**: it looked shipped and was not in force.

  Underneath it, `minLeadDays()` branched on `psd2_675g` alone. `dcd_termination_days`,
  `p2b_standstill_days`, `eecc_min_days` and `privacy_advance_days` sat in the published config with
  no reader, so an operator who raised the standstill because their contract demanded it changed
  nothing — and nothing said so. The irony was measurable: the guard that refuses an *unknown*
  regime justifies itself by saying it would "silently fall back to a tunable default instead of its
  statutory notice period", which is what four **known** regimes were doing.

  Every regime now resolves its own period, and mode and regime are combined with `max()` rather
  than chosen between — a deemed-consent change under P2B owes both the § 308 Nr. 5 benchmark and
  the Art. 3 standstill, and letting the regime win would have cut a 60-day window to 15. Statutory
  floors (`psd2_675g` 60, `p2b` 15, `eecc` 30) may be lengthened and never shortened, by config or
  by a per-document override; `gdpr` has no floor, because WP260's "well in advance" is guidance
  rather than a number, so it stays tunable in both directions. An unregulated info-only change is
  unaffected.

  `dcd_termination_days` is deliberately **not** mapped: it is the § 327r Abs. 3 free-termination
  window, which runs from the later of notice and modification. It is a figure the notice states,
  not a period before it, and reading it as a lead time would assert a statutory rule that does not
  exist.

  Two guards come with it. Declaring a regime on a **silent editorial** change is now refused —
  saying "this change is regulated" and "no notice is owed" at once left the regime's period applied
  to nothing. And the regime→period map is total over the known regimes, held by a test, so a regime
  added later cannot arrive without someone deciding where its period comes from; `null` is a valid
  answer, but it has to be written down.

- **`legal-consent:doctor` reported a value as lost that was reaching the runtime.** It walked into
  a top-level **list** and compared it by index. A host that deliberately carries fewer locales than
  the package default — `['en']` against `['de', 'en']` — was told that `locales.1  (package
  default: en)` "NEVER reaches your runtime config", about a value sitting at index 0 and working
  perfectly. For a list the index is order, not identity, and its length is the operator's decision.

  Because the doctor is meant as a gate step, this was a permanently red lane with two exits and
  both were wrong: adopt a locale you do not publish (which means publishing a second binding legal
  text), or delete the step and lose the genuine findings with it.

  Lists are now compared as **sets**, reported separately and never as a failure, naming the honest
  fact instead — which member of the default you do not carry. Reordering or extending a list says
  nothing at all. Associative blocks are unchanged: there a missing key really is a defect, and it
  still exits non-zero.

  There is deliberately no `--ignore` flag. An escape hatch over the failing class is how a check
  gets hollowed out, and the case that needed one was a false positive — fixed rather than made
  suppressible.

- **On Livewire 4 the consent gate locked every signed-in subject out of the application.** The gate
  has always allowlisted Livewire's own endpoints, because the bundled re-consent form is a Livewire
  component: ticking the box POSTs to Livewire's update channel, and a gate that refuses that channel
  refuses the one screen able to clear it. The allowlist matched the literal path `livewire/*` —
  which is where Livewire 3 mounted its endpoints and where Livewire 4 never does. Livewire 4 derives
  the prefix from `APP_KEY` (`/livewire-<8 hex>/`), so the pattern matched nothing: the form rendered,
  the box ticked, and submitting came back `409 legal_consent_required`. Only `logout` still worked,
  and signing back in returned to the same screen — the subject could neither consent nor leave.

  The gate now **resolves** Livewire's endpoints from the installation instead of assuming their
  path, and it covers the whole prefix rather than the update channel alone — the browser fetches
  Livewire's JavaScript over a separate request to a sibling path, and redirecting that one leaves
  the re-consent screen without the script that submits it. The literal `livewire/*` pattern stays
  for hosts pinned to the older layout, a custom `Livewire::setUpdateRoute()` path is resolved on
  top, and an installation without Livewire is untouched.

  **If you allowlisted `livewire-*` (or your own hash) to work around this, you can drop it.** Do not
  keep a hash: it is correct only for the `APP_KEY` it was read from, so it passes in development and
  silently stops matching in production.

  The reason this survived twelve green tests is worth stating: they all drove the form through
  `Livewire::test()`, which calls the component directly and raises no HTTP request, so the
  middleware never ran. The proof is now an HTTP request to the endpoint Livewire actually
  registered, resolved rather than written out.

- **A version tag could not be pushed at all.** The `pre-push` release gate required a green
  serial mutation run on the tagged tree before any `vX.Y.Z` push. Mutation is no longer
  mandatory anywhere — it runs nightly or on request, and a missing or stale score is
  information rather than a refusal — so `.mutation-ok` is now written only by a run nobody
  starts by hand. The result was not a slower release but an impossible one: the tag push could
  be satisfied only by bypassing the hook.

  The arm is **not** removed; a tag with no gate is worse than a tag with the wrong one. It now
  gates on `.just-all-ok`, the receipt that still means something — `just all` proves the
  statics, 100% line and type coverage, the cross-engine Postgres/MySql suites and the real
  browser suite on the exact tagged tree. It is the same receipt `main` already gates on, so a
  release that pushed `main` and then its tag needs no second run. The `main` arm is unchanged.

  The guard was rewritten to drive the real hook in a throwaway repository rather than to match
  its text, and it pins the new rule from both sides: a mutation receipt **alone** must never
  open a tag push, or the retired dependency could come back with every other assertion staying
  green.

## [0.12.0] - 2026-08-06

**Change notices reached the wrong people, or nobody, and said too little when they arrived.** This
release is mostly repair: three defects that each made a legally required notice fail silently, plus
the feature they were blocking — a notice that can finally say what changed.

**Read the upgrade guide before deploying.** The audience fix turns a path that reached nobody into
one that reaches every party to a contract, and the first sweep after upgrading is the first time
those notices actually leave the queue.

### Added

- **A notice can finally say WHAT changed.** Describe a pending change per document and locale, and
  the notice carries it — a headline, an impact statement, and a typed list of entries:

  ```php
  use Pushery\LegalConsent\Facades\ChangeItems;

  ChangeItems::for('terms', 'de')
      ->headline('Wir haben zwei Auftragsverarbeiter aufgenommen.')
      ->impact('Deine Kontodaten werden künftig auch in Irland verarbeitet.')
      ->added('Cloudflare, Inc.', partyName: 'Cloudflare, Inc.', partyLocation: 'Irland (EU)', purpose: 'Auslieferung')
      ->restricted('§ 7 Haftung', 'Haftung für einfache Fahrlässigkeit ausgeschlossen.')
      ->save();
  ```

  Two fields rather than one, because they are two obligations: § 327r Abs. 2 Satz 2 Nr. 1 BGB wants
  the characteristics of the change, and WP260 rev.01 Rz. 31 separately wants its likely impact.

  The publish **freezes** that draft onto the version inside the same transaction — a transition of
  the same row, not a copy, so the text on file and the text a subject saw cannot drift. Frozen
  means frozen: a database trigger on PostgreSQL and MySQL refuses UPDATE and DELETE, and a model
  hook covers SQLite.

  The six entry types (`added`, `removed`, `modified`, `clarified`, `extended`, `restricted`) are
  not a taxonomy of edits but the distinctions that decide what else the notice owes. `extended` is
  the one a naive list misses: something optional becoming mandatory reads as a bonus and is a
  narrowing. An adverse entry now makes the free-termination line mandatory whether or not the
  operator set `offers_termination`, because § 675g Abs. 2 Satz 3 BGB ties that notice to the change
  being disadvantageous rather than to a flag.

  Third-party entries carry the facets EDPB Opinion 22/2024 Rz. 22 expects — who, where, contact,
  purpose — named by legal function rather than as "sub-processor", so the same columns describe a
  new payment provider or joint controller.

  **The delta is rendered as mail LINES, never as a replacement view.** That is what puts it into
  `legal_notices.notice_body` and its sha256 automatically: a delta the subject can read but the
  proof row does not contain would leave the record understating what was communicated.

  Nothing about this is required. A version with no description renders exactly the notice it
  rendered before. `change_items.required` turns it into a release precondition once your process is
  ready; it ships off, because a package that started refusing existing releases the day it shipped
  a new field would be forcing a feature rather than offering one.

  `legal-consent:changes {key} {locale} [--clear]` prints or discards a pending description.
  `legal_documents.change_summary` is superseded and stays untouched — it is varchar(255), frozen
  after INSERT, and could never have held a list.

- **`legal-consent:dispatch-notices --dry-run`** reports the audience of every due version and
  sends nothing, writes no proof row and stamps no watermark. The non-gating modes reached nobody
  until this release, so the first real sweep afterwards is also the first time an operator's
  info-only changes actually leave the queue — for a large installation that is a fan-out they have
  never seen.
- **`notifications.max_recipients_per_run`** holds back any version whose audience exceeds it —
  **without stamping the watermark**, so nothing is lost and the same notice is still owed on the
  next run. Release it with `--force`, or raise the limit. It ships as `null`, and that default is
  deliberate: a limit that were on by default would withhold a legally required notice from every
  installation that never asked for one, which is the failure this release removes and the more
  expensive direction — under P2B Art. 3(3) a change implemented without notice is void, while an
  oversized send is merely expensive.
- **Every run now names the audience per version before it sends**, not only `--dry-run`. The size
  of a send is the one number an operator cannot recover afterwards, and the aggregate line at the
  end cannot say which version it belonged to.
- **`legal-consent:renotify {key} {locale} {version?}`** clears a version's notice watermark so the
  next sweep considers it again. It exists for the cohort the audience defect left behind: those
  versions are stamped as notified, so nothing would ever revisit them. It clears the watermark and
  nothing else, and reports a version that was never swept as such rather than as repaired.

### Changed

- **Deemed consent now requires a delivered notice, and refuses without one.**
  `legal-consent:close-objection-windows` deemed acceptance from the ledger alone: nothing ensured
  the § 308 Nr. 5 lit. b warning had ever been delivered, although that warning is a validity
  condition of the fiction rather than courtesy copy. Silence that binds without it produces a
  consent record the package can refute from its own proof table.

  It now deems only subjects carrying a `legal_notices` row for that version whose
  `mandatory_content_ok` is true, reads that proof once per batch rather than once per subject, and
  **exits non-zero naming how many subjects it refused** — a silent skip here is indistinguishable
  from "nobody was owed anything". A subject who objected, terminated, or already holds the version
  is not counted as a deficiency; only one who would otherwise have been bound.

  This was masked until this release, because the audience defect meant the fiction applied to
  nobody at all. **It also makes `durable_medium.proof` a prerequisite of deemed consent**: with it
  off no proof row is ever written, so the sweep refuses to close any window rather than deem an
  entire population against no evidence, and `legal-consent:doctor` reports the contradiction.

### Fixed

- **An info-only or deemed-consent change reached nobody at all.** The affected-subject resolver
  selected on a major-version bump, while the publisher refuses a non-gating mode on a major bump of
  a contract — so such a change is necessarily a minor bump, and a minor bump never satisfies
  "MAX(major) < this major". The two sets never intersected. The sweep reported success over an
  empty audience, wrote no proof row, and stamped `notified_at` anyway, so no re-run recovered it.
  The documented recipe for an info-only change was exactly this shape.

  The audience is now mode-dependent: a gating change still addresses only the subjects its
  middleware will block, and a non-gating change addresses **every current party**. A notice duty
  under § 327r Abs. 2 BGB, § 675g Abs. 1 BGB, P2B Art. 3(2) or DSA Art. 14(2) attaches to being a
  party, not to holding an outdated version — and under P2B Art. 3(3) a change implemented without
  notice is void, so under-reaching was the expensive direction.

  **This is a behavior change with a real fan-out.** See the upgrade guide before deploying.

- **Silence bound nobody either.** `legal-consent:close-objection-windows` shares that audience, and
  its decision carried the same assumption one layer down: it deemed acceptance only where the
  subject's major was behind the version's, which for a lawful deemed-consent change is never true.
  It now compares the version. Only the active version is ever swept and the publisher refuses a
  downgrade, so "not this version" is exactly "older than this version" here.

- **`mandatory_content_ok` could not be `false` for a re-consent notice, whatever the input.**
  The flag is written immutably into the `legal_notices` proof row and is meant to record whether
  the notice carried the line its notice mode legally requires. `ReconsentRequired` resolved that
  line through a helper that falls back to hardcoded German for every mandatory key, so a locale
  with no translation at all still certified as complete — a notice whose text resolved from
  nothing was recorded as compliant. The check now asks the translator directly. The fallback
  stays on the display path: a subject who receives the notice in the wrong language is better
  served than one who receives an empty mail, and it is the proof row's job to tell the truth
  about it.

- **A deemed-consent notice that offers free termination and then omits the line certified as
  complete.** For a payment contract § 675g Abs. 2 Satz 3 BGB puts the termination notice on the
  same footing as the § 308 Nr. 5 lit. b silence warning, so dropping it is the same class of
  defect. Checked only where it is owed — a version offering no termination right owes no line.

- **Every change notice after the first one in a sweep went out in the first one's language,
  while the proof row recorded the right one.** `legal-consent:dispatch-notices` notifies each
  due version in that version's locale, and it pinned that locale through
  `Notification::locale()`. On Laravel 13 the facade stores the locale on the channel manager,
  which memoizes a notification sender the first time anything is sent — so the sender keeps the
  locale of the first send for the rest of the process, and the queue path then overwrites each
  notification's own locale with that frozen value. A sweep publishing German, Spanish, Italian
  and Dutch versions therefore mailed German to all four audiences.

  The damage is not the wrong email. `legal_notices` is append-only, its rows are rendered under
  the version's locale directly, and they are the durable-medium evidence that a legally required
  notice went out — so the row certified a Spanish notice that was never sent, and neither the
  model nor the database trigger will let that row be corrected. The locale is now pinned on the
  notification itself, which the sender does not overwrite. If your own code calls
  `Notification::locale()` anywhere in the same process, it still freezes the sender for
  everything that follows, including this sweep.

- **The re-consent notice asked you to agree "in time" without ever saying by when.** The
  `contract.consequence` line carried no `:deadline` placeholder in any of the seven bundled
  locales, although the notification computes the date from `enforce_from` and has always passed
  it in. § 308 Nr. 5 lit. a BGB requires an adequate period for an express declaration and
  § 327r Abs. 2 Satz 2 Nr. 1 BGB the time of the change; a notice with no date states neither.
  A version with no enforcement date has no date to name and now uses a separate
  `contract.consequence_undated` line rather than rendering a gap. If you have published your own
  `notifications.php`, add both keys — the shipped English wording is
  `Please agree by :deadline …` and `Please agree in time …`.

## [0.11.0] - 2026-08-04

Only the optional WireKit view variants are affected. If you publish the plain stubs, write
your own markup, or use no UI at all, nothing in this release reaches you: no migrations, no
config keys, no change to the PHP API.

### Changed

- **The WireKit view variants now announce WireKit's own screen-reader strings in German, and
  the documented floor moves to `pushery/wirekit` ≥ 2.26.0.** Inside those views a few strings
  belong to WireKit rather than to this package — the external-link hint on the full-text link,
  the sr-only prefix on the admin policy notice, the dismiss label. They ran through `__()` with
  the English text as the key, and WireKit shipped no catalog of its own, so a German consent
  surface announced `(opens in new tab)` and `Notice:` to a screen reader while every visible
  word around them was German. WireKit 2.26.0 ships and registers `de`, and it arrives with no
  publishing step and no configuration.

  Nothing renders differently to a sighted reader, which is exactly why this went unnoticed
  across three releases: no visible text changes, no test that reads the page for meaning fails,
  and the only person affected is the one who cannot see the screen — on the surface where a
  person is deciding something legally binding. The package's test suite now asserts the German
  announcement in the rendered markup, so it cannot regress silently.

  **Two of this package's seven bundled locales are covered.** WireKit's catalog is `en` and
  `de`; in `es`, `fr`, `it`, `nl` and `pt` those strings are still announced in English. That is
  measured in the rendered stub rather than inferred, and it is not something this package can
  fix for you: the keys are JSON *string* keys and therefore application-global, so shipping
  translations for them here would silently retranslate every other WireKit component in your
  app. [The UI documentation](https://docs.pushery.com/legal-consent-for-laravel/user-interface)
  shows where to put them in your own `lang/{locale}.json`.

  Below 2.17.1 two older breakages still apply and are unchanged: the admin editor loses
  everything typed into it, and the manager table cannot emit a row header.

## [0.10.0] - 2026-08-03

### Fixed

- **The package now declares every Laravel component its code imports.** It uses focused
  `illuminate/*` components rather than the full framework, and four of them were missing from
  the manifest: `illuminate/auth`, `illuminate/cache`, `illuminate/http` and
  `illuminate/routing`. An install without `laravel/framework` therefore resolved a dependency
  set the code could not run on and failed with a class-not-found the moment the service
  provider booted. `illuminate/log` is named too — the `Log` facade is called on two shipped
  paths and no other declared component pulls it in — and `illuminate/bus` and
  `illuminate/collections` were reachable through other components but undeclared. Nothing
  changes for an application that already has the full framework.

- The migration that freezes published legal texts refuses to build its trigger from a column
  name that is not a plain SQL identifier. The MySQL and SQLite variants have to list the
  protected columns by name, and they read that list from the database's own catalog — safe in
  practice, but "it cannot be hostile" was an assumption rather than something the code checked.
  It now stops before a single character of an unexpected name reaches a statement.

- The optional v1 backfill migration no longer coerces values it cannot trust. It read the
  authenticatable model and the default locale out of configuration as strings without checking,
  so an application whose auth configuration holds something else would have written the literal
  `Array` into `subject_type` for every imported row; both now fall back. It also cast a raw
  database id to an integer, and PHP turns a non-numeric value into `0` — which attaches a
  stranger's acceptance to whichever user has that id. Only an integer, or a string of digits
  that survives the round trip, is imported now; anything else leaves its row behind for the
  operator to see. And `getMorphClass()` is no longer called on any class that merely exists,
  which aborted the backfill on a non-Eloquent model before it wrote a single row — so that one
  failure, unlike the two above it, left nothing behind to clean up.

- **Accepting a page that binds nobody is refused instead of failing.** An `informational`
  document carries no acceptance sentence, and the two entry points that append an acceptance —
  `Consent::accept()` and `Consent::record()` — had no check for the class. `accept()` reached the
  fingerprint helper, which now refuses such a document, and the untyped failure left the JSON API
  as a `500`; `record()` reached the insert, where the ledger's wording snapshot is `NOT NULL`, and
  the caller got a raw database integrity error. Both now throw `NotConsentBearingException` before
  anything is written, and `POST /legal/consent` answers `422` with an `error` of
  `not_consent_bearing` — the sibling of `not_withdrawable`, `not_objectable` and `not_terminable`.
  The package's own default registry ships such a document, so this was reachable with a key no
  consumer typed.

- **An informational page no longer freezes an acceptance sentence it never asked for.**
  `ui_wording` is the exact sentence a subject clicked: it cannot be changed after publish, it is
  copied verbatim into every ledger row, and it is folded into the hash chain. An `informational`
  document — an Impressum, a cookie policy, an accessibility statement — asks the reader for
  nothing, but the render pipeline had no branch for it and fell through to the default sentence,
  so publishing one froze "Ich habe die Bedingungen gelesen und akzeptiere sie." into a page that
  binds nobody, permanently. Such a document now carries no sentence at all, and a wording
  supplied by its source is dropped rather than stored.

### Changed

- `LegalDraftSaved` and `LegalDraftReviewed` no longer use the framework's `Dispatchable` trait.
  Both are dispatched with `event(new …)` and the trait only added static `dispatch()` helpers,
  which nothing called, while being the one imported symbol with no standalone component behind
  it. If you dispatched either event with `LegalDraftSaved::dispatch(…)`, use
  `event(new LegalDraftSaved(…))`.

  To be precise about what this does and does not buy: the component manifest now matches what
  the code imports, but a genuinely framework-free install is still out of reach — shipped code
  calls fifteen global helpers that only the full framework defines. That is an open question
  about what this package should promise, not an oversight, and it is tracked.

- **`Consent::object()` and `Consent::terminate()` refuse the document classes they cannot apply
  to**, the way `withdraw()` always has. An objection now reaches a contract (a Widerspruch under
  § 308 Nr. 5 lit. a BGB) and a privacy notice (Art. 21) but not a consent — which is withdrawn,
  not objected to — and a termination reaches only a contract. A refused call throws
  `NotObjectableException` or `NotTerminableException`. This matters because the ledger is
  append-only: a row asserting a state that does not legally exist cannot be corrected, and every
  later reader takes it as proof.
- `ui_wording` is nullable — **one new migration ships, so run `php artisan migrate`** — and
  `Document::$uiWording` / `PublishedDocument::$uiWording` are `?string`. Only an `informational`
  document has none; every other class still fails loudly when no sentence resolves. Code that
  renders the wording of an arbitrary document needs a null check — see the upgrade notes.
- **The migration that freezes published legal texts now REFUSES an engine it cannot protect —
  and that includes MariaDB.** PostgreSQL, MySQL and SQLite each get a trigger; anything else used
  to migrate successfully and leave `legal_documents` with no trigger on it and no signal anywhere
  — the immutability this package builds its evidentiary weight on, silently absent. A migration
  that stops is recoverable; a proof table that only looks frozen is not.

  Name the engines, because "MySQL gets a trigger" does not cover the one that reads like it does:
  Laravel returns the driver name from your connection configuration verbatim and ships `mariadb`
  as its own driver, so a MariaDB connection is never seen as `mysql`. MariaDB, SQL Server
  (`sqlsrv`) and any custom driver are refused. This reaches **existing** installations, not only
  new ones — the migration added in this release re-installs the trigger, so an upgrade is where
  a fourth engine finds out. The refusal is raised before anything is altered, so a refused
  `migrate` leaves the schema untouched rather than half-applied. The upgrade notes give the
  operator's options.
- The JSON API answers a refused objection or termination with `422` and an `error` of
  `not_objectable` / `not_terminable`, the way `POST /legal/withdraw` always has. Without it a
  refusal reached the client as a `500` — an "our fault, retry" for a request that is simply not
  a thing.
- **A `document_key` that is not published is answered as the client error it is, on every
  surface.** The JSON API returns `404` with an `error` of `unknown_document`; the Livewire
  components abort with `404`. Both used to surface as a `500`, which tells a client "our fault,
  retry" — on endpoints that append to a ledger — and files a consumer's typo as an outage of this
  package in their monitoring. It is not only a typo that gets there: a document unpublished
  between the render and the click reaches the same path from a legitimate button. If you check
  for `500` on these endpoints today, check for `404` instead.
- **The Livewire components answer a transition a document's class cannot carry with `404` too**,
  rather than letting the manager's refusal surface as a `500`. The refusal itself is unchanged —
  it is what keeps rows asserting legally impossible states out of an append-only ledger. What the
  subject sees is a `404` with no detail: the sentence names the document key and its legal class,
  which is the template author's problem and none of the subject's business. It rides on the
  exception, and since Laravel never reports a `NotFoundHttpException` it reaches your log and your
  error page just as little — report `404`s yourself if you want to see these. The JSON API keeps
  `422` here, because a machine client can act on the difference between "no such document" and
  "not that kind of document".
- **The re-consent form no longer breaks when a document is unpublished mid-flight.** `submit()`
  treats a document that has stopped being published exactly as it treats one that changed: it
  clears the stale ticks and asks the subject to review what is actually current. It used to be a
  `500` on the primary button of the re-consent gate — and because the enforcement middleware keeps
  gating, a subject who hit it could neither clear the gate nor get past it. The window is wider
  than it sounds: the outstanding list is served from a cache while the acceptance re-resolves
  against the database.
- **`GET /legal/status` answers `{}` instead of `[]` when nothing is published.** The payload is a
  map keyed by document key, but PHP cannot tell an empty map from an empty list, so the empty case
  serialized as a JSON array — and a client that decodes it into a dictionary failed on exactly the
  response that carries no other sign of trouble. The populated shape is unchanged.
- `DefaultConsentManager::acceptanceFingerprint()` refuses an informational document instead of
  hashing an empty sentence. Nothing accepts such a page, so nothing needs to fingerprint one.

### Added

- **The settings component can switch off the transitions your product has no answer to.**
  Livewire dispatches to any public method of an embedded component, so removing a button from a
  published view never switched anything off — `<livewire:legal-consent.consent-settings
  :allow-objection="false" :allow-termination="false" />` does. A disabled action returns `404`,
  and both flags are locked server-side.
- Headings for three conventional informational document keys — `imprint`, `cookies` and
  `accessibility` — in all seven bundled locales. Rename or remove them freely; they are
  conventional keys, not reserved ones.

### Documentation

- The French withdrawal-confirmation copy uses the informal register the other six locales use.
  It was the one string in `lang/fr` that addressed the reader formally.

- `README.md` no longer tells a reader to run the test suite. Neither the suite nor the PHPUnit
  configuration is part of the published package, so that command had nothing to run from an
  installed copy — the same defect fixed in `CONTRIBUTING.md` below, on the surface that was
  missed. It now states the quality bar as a fact and points at the development repository.

- `CONTRIBUTING.md` no longer prescribes commands that cannot run from the published package. Five
  of the six it listed need a configuration file that is deliberately not shipped, so the third
  step failed with "no error configuration file found" for anyone who followed it. It now states
  the quality bar as a fact about how the package is maintained, and adds the local PHP
  requirement — 8.4.1 for development, while the package itself installs on 8.4.0.

## [0.9.0] - 2026-07-26

### Changed

- **The published WireKit views now require `pushery/wirekit` ≥ 2.17.1** (previously ≥ 2.13).
  They were relying on capabilities that arrived in that release, and below it two things fail
  without saying so: the admin editor's binding lands on the wrapper instead of the textarea, so
  everything typed into it is lost on save, and the manager table cannot emit a row header, leaving
  every status cell without a programmatic association to its document (WCAG 1.3.1). If your app
  publishes `--tag=legal-consent-wirekit`, upgrade WireKit before taking this release.

- The WireKit admin editor binds with a plain `wire:model` and declares its own toolbar, instead of
  the imperative `$wire.set` binding and WireKit's `basic` preset it used while those paths were
  unreachable upstream. The toolbar set is now this package's decision rather than whatever the
  preset happens to offer — every command in it produces markup the sanitizer keeps, so an admin
  can no longer format a clause that silently disappears on save.

### Fixed

- The WireKit manager table heads each row with the document it describes (`<th scope="row">`), so
  a screen reader announces "terms" with the status cell instead of leaving a bare "not written"
  adrift in a grid (WCAG 1.3.1). The plain stub always did this; the WireKit variant could not,
  because the component could only emit `scope="col"`.

### Documentation

- How to get WireKit's own screen-reader strings — `(opens in new tab)`, an alert's `Notice:`
  prefix, `Dismiss` — into a non-English locale. They are translatable but ship English-only, and
  WireKit's reference list publishes to a path Laravel's JSON loader does not read, so the working
  answer (your app's `lang/{locale}.json`) is now written down. This package deliberately does not
  ship those keys: JSON string keys are app-global, so defining them here would retranslate every
  other WireKit component in your app.

## [0.8.0] - 2026-07-26

### Added

- A fourth document class, `informational`, for a page you must **publish** but which binds
  nobody: an Impressum (§ 5 DDG), a cookie policy, an accessibility statement. It uses the same
  machinery as everything else — the draft editor, the review gate, the translation seam, the
  sanitizing pipeline, the frozen published row — and carries none of the consent semantics: it
  never appears in the registration checklist, never writes a ledger row, never gates access, and
  never sends a notice. Publish it with `--editorial`; the other modes are refused, because they
  each describe an audience that does not exist for a page nobody accepts.

  It is also the one type with a locale fallback on the read path: a missing translation falls
  back to your `default_locale`. Everything a subject agrees to keeps the strict behavior — a
  contract published only in `de` still returns `null` under an `en` URL, because showing one
  language's contract under another's is the substitution this package exists to prevent. An
  Impressum has no such risk and a blank page fails the duty to be reachable.

  Register it with `'legal_basis' => 'informational'`.

### Changed

- `LegalDocumentReleaser` no longer takes a `TenantContext` — it never used it. Resolve the class
  from the container (`app(LegalDocumentReleaser::class)`) and nothing changes; only code that
  constructs it by hand with three arguments needs the third one dropped.

### Fixed

- Reclassifying a **binding** document as `informational` is refused. A contract or privacy
  notice that subjects have been asked to accept cannot be republished under a basis that binds
  nobody: it would silently remove the gate while their recorded acceptances stayed on file, and
  nothing would look wrong. Publish it under its existing basis, or register the page under a new
  key. The reverse direction stays open — becoming stricter is always safe.
- The notice banner ignores informational pages, so a row marked as an info push — by hand or by
  a restored dump — cannot put "please take notice" in front of every visitor for a page that asks
  them for nothing.
- `statusFor()` no longer reports an informational page as permanently outstanding. It computes
  that field from `! requires_explicit_optin`, which is the same value a contract carries, so a
  page nobody accepts sat at `accepted_major = 0` forever — a row a "your agreements" screen would
  render and no subject could ever satisfy.

## [0.7.0] - 2026-07-26

### Added

- `legal-consent:doctor` reports how a **published** `config/legal-consent.php` differs from the
  package's own, and changes nothing. Publishing freezes a copy, and `mergeConfigFrom()` is a flat
  merge: a whole new top-level block reaches you, but a key added *inside* a block your published
  file already declares never arrives — at runtime it is not undocumented, it is gone, with the
  package default replaced by an older file that never heard of it. The reverse rots too, and a
  stale entry naming a class that has since been removed fails when something resolves it, pointing
  at your config rather than at the upgrade. The command names both. It exits non-zero only for
  keys that never arrive, so it is usable as a CI check; your `documents` registry is left alone in
  both directions, because curating it is your call.
- `PublishedDocument::acceptanceFingerprint()` — the value the accept-time guard compares against,
  now reachable from the documented read path. Previously it existed only for the Eloquent model,
  so a consumer rendering its own legal page had to rebuild the hash by hand (a second
  implementation, which is exactly what makes a guard stop being one), record `contentHash` alone
  (it covers the sanitized body, **not** the acceptance sentence the subject read), or bypass the
  DTO. `DefaultConsentManager::acceptanceFingerprint()` accepts both types now, and the DTO method
  delegates to it, so there is still one implementation.
- `PublishedDocument::$tenantId`, so a multi-tenant consumer can confirm which tenant's text it is
  holding. Reads were already confined to the current tenant by the model's global scope; this is
  the part that lets you check rather than trust.

### Fixed

- An **empty** acceptance sentence can no longer be published. The translation branch of
  `resolveWording()` only checked whether the translator returned something other than the key,
  which catches an absent translation but not `'terms' => ''` in published lang files. That matters
  because `ui_wording` is frozen proof — it is copied verbatim into every consent row and folded
  into the hash chain, and the immutability trigger refuses to change it afterwards — so an empty
  sentence was permanent, and rendered as a required checkbox with no accessible name: a submit
  blocker whose cause was invisible. Both branches now require a non-empty sentence and otherwise
  fall through to `MissingAcceptanceWording`, as designed.

### Changed

- The full documentation moved to <https://docs.pushery.com/legal-consent-for-laravel/> and the
  README is now a showcase that links to it. Every section it used to carry — installation, the
  publish tags, recording consent, the four notice modes with a worked example each, content
  sources, the admin screens, the UI levels, retention, and the complete configuration and
  command reference — is on the portal, restructured rather than shortened. The README keeps what
  introduces the package: what it does, how to install it, and where to read the rest.
- README links to `art/header.png` and `UPGRADE.md` are absolute URLs on the repository now.
  Both paths are `export-ignore`d from the Composer dist, so the previous relative links
  resolved on GitHub but not from an installed package.
- Shipped prose — docblocks, inline comments, the Blade stubs, the translation files and the repo
  meta documents — is US English throughout, and a test now holds it there. Nothing behavioral
  changed: the ARIA `aria-labelledby` attribute and the `analyse` command names are identifiers,
  not prose, and are untouched.

### Removed

- The `docs/` directory is no longer part of the public SHIP allowlist. It was announced here but
  never reached a release, and documentation is now published through the portal instead — a
  second, public copy of the same pages would only drift from it.

## [0.6.0] - 2026-07-22

Deep-audit hardening. **One breaking change:** the tamper-evidence chain serialization is now
injective, which changes every computed chain hash — a chain written by any earlier version no longer
verifies, and UPGRADE.md documents the one-time chain reset. Everything else is additive or a fix: the
registration path can opt into the accept-time guard the re-consent form already had, the legal-notice
sweep is resumable and batched, the registration trio resolves through one locale chain, and a
repeated identical status message is announced instead of passing in silence.

### Added

- **An opt-in accept-time guard for the registration path.** A registration checklist item now exposes
  `contentHash` (the render-time fingerprint) and `hashField()` (`legal_{key}_hash`); render that hidden
  input — the `consent-checkboxes` stub does it automatically from an item's `->toArray()` — and a
  version published between page load and submit is caught (`DocumentChangedException`) instead of
  silently freezing a text the visitor never saw, the same guarantee the re-consent form gives. It is
  opt-in: a form that does not render the field keeps the prior behavior exactly.

### Changed

- **The legal-notice sweep is resumable and batched.** `legal-consent:dispatch-notices` processes
  affected subjects in chunks — one notification `send()` call and, the actual round-trip saving, one
  pseudonym-token lookup per ledger instead of two per subject (the queued notification jobs and the
  proof-row inserts stay one per subject). When durable-medium proof is on, a run
  killed or overtaken mid-sweep (the 120-minute overlap lock can expire on a large population) now
  resumes on the subjects still owed a notice and does not write a second proof row for one already
  notified — delivery stays at-least-once (no unique constraint), but the bulk of the duplication a
  lock-expiry overlap used to cause is gone.
- **BREAKING (tamper-evidence): the ledger hash-chain serialization is now injective.** The canonical
  form that feeds each row's `prev_record_hash` collapsed `null`, `''` and a `false`/`0` to the same
  bytes and joined fields with an unescaped `\x1f`, so two distinct rows could share a hash — a forged
  row could be crafted to collide onto a real one. Each field is now emitted self-delimiting
  (`N` for null, else `S<len>:<value>`). This **changes the computed hashes**, so any tamper-evidence
  chain written by an earlier version no longer verifies after upgrading — the previous `\x1f` format
  was byte-identical across **v0.1.0–v0.5.0**, so every prior release is affected, not only v0.5.0
  (`legal-consent:verify-ledger` will report a break). This is a deliberate pre-1.0 correctness break;
  if you enabled `tamper_evidence` on any prior version with persisted rows, treat this as a chain
  reset — see UPGRADE.md for the re-baseline steps.
- **The registration checklist order is pinned to engine-independent byte order.** Keys are sorted
  with `SORT_STRING` so the checkbox order never depends on the database collation or on numeric
  coercion — a package-defined order rather than one inherited from the environment.

### Fixed

- **The notice sweep uses the portable keyset seek on MariaDB and unknown drivers.** The sargable
  row-value tuple seek is now opt-in for PostgreSQL and SQLite — the engines proven to range-scan the
  composite index. MariaDB (which reports its own driver name, never `mysql`, since Laravel 11),
  MySQL, SQL Server and any unknown driver keep the portable OR-form seek, so a large affected
  population no longer silently degrades to a non-sargable plan (or invalid syntax) on those engines.
- **The WireKit admin editor now announces a stale-source warning.** Its stale-source region is
  always present in the DOM with only the text gated (matching the plain stub), so a staleness that
  flips true as the result of a save is announced by the screen reader instead of being inserted
  together with its text, which is never spoken (WCAG 4.1.3).
- **The v0.5.0 "banner render costs zero queries" claim is store-qualified.** It holds on a non-DB
  cache store (redis/memcached/file/array); on the framework-default `database` store each active-set
  lookup is itself a cache-table read, so the reads move to the cache table rather than disappearing.
  Point `LEGAL_CONSENT_CACHE_STORE` at a non-DB store for the full saving.
- **A repeated identical status message is re-announced (WCAG 4.1.3).** The re-consent form, the
  "my consents" screen and the admin manager and editor now bump a monotonic nonce on every status
  write, so a message set twice (a re-consent race firing twice, a repeated save) re-announces in the
  `aria-live` region instead of staying silent. A re-consent submit with nothing ticked now shows a
  prompt (new string in all seven locales) instead of reading as a dead no-op.
- **Registration resolves its rules, checklist and recorded row through the same locale chain.** A
  mandatory document published only in the configured `fallback_locale` (not the default) is now
  validated and displayed, not merely recorded — all three sides resolve
  `seen → fallback_locale → default_locale` identically, so the form can never require or record a
  document it did not show.

### Security

- **The opt-in "return to intended URL" now refuses a cross-origin target.** When
  `legal-consent.routes.return_to_intended` is enabled, a cleared re-consent gate returns the subject
  to `url.intended`. That value is derived from `redirect()->guest()`, which can fall back to the
  `Referer` header, so a poisoned external (or protocol-relative) origin is now dropped for the
  configured home route — the post-consent redirect can no longer be turned into a phishing hand-off.
  The same-origin check also drops the shapes a browser resolves but `parse_url` does not: a
  backslash authority (`/\host`) and a leading-control-character prefix.
- **The re-consent form fails closed when a ticked document has no render-time hash.** A document
  ticked while momentarily not outstanding (its fingerprint never captured) that becomes outstanding
  by submit no longer skips the accept-time guard — it clears the ticks and asks for a review instead
  of recording an acceptance of a version whose text was never rendered.

## [0.5.0] - 2026-07-21

Two changes alter existing behavior — both deliberate, both about the proof being right rather than
merely present. The ledger models are no longer mass-assignable (write through `forceCreate()` /
`forceFill()` if you wrote rows directly), and registration now derives its rules, its checklist and
its recorded row from the same resolution, so the consent section stays dormant until you publish.

### Added

- **A bundled Laravel Boost skill.** `resources/boost/skills/legal-consent-for-laravel/SKILL.md`
  ships adoption guidance Boost surfaces inside consuming applications — install, publish a version,
  enforce the gate, read the frozen row, and the anti-patterns that silently break the proof. The
  release pipeline refuses to publish without it, or while the scaffold placeholder is still present.
- **An umbrella publish tag.** `php artisan vendor:publish --tag=legal-consent` publishes the
  standard set — config, migrations, views and lang — in one command, while every group stays
  individually addressable. Three groups stay deliberately outside it, because publishing them
  unasked would be destructive or contradictory: `legal-consent-users-cache` (drops a column from
  your `users` table), `legal-consent-backfill`, and `legal-consent-wirekit` (overwrites the plain
  view stubs). The README shows both forms, and the package now carries a Laravel version badge.
- **The enforcement gate takes a configurable subject predicate.** `legal-consent.gate.subject_filter`
  — a `fn (Model): bool`, or an invokable class-string which stays `config:cache`-safe — scopes which
  authenticated subjects the gate blocks, so it can be ordered after the app's own
  verification / onboarding gates instead of overtaking them (e.g. not asking an unverified user for
  legally-binding consent first). Null keeps the default of gating every authenticated subject; a
  misconfigured predicate fails safe (the subject stays gated).
- **Accept-time content-hash guard against a mid-session release (Art. 7(1)).** `Consent::accept()`
  takes an optional `$expectedContentHash` — the hash the subject was shown, captured at render. If
  the active document has since been re-released to different content, acceptance is refused with a
  `DocumentChangedException` (the headless API returns `409 document_changed`) instead of freezing a
  version the subject never read. The bundled re-consent form captures the hash at render and
  re-shows the current text on a mismatch; passing no hash keeps the prior behavior.
- **The tamper-evidence chain can be HMAC-keyed.** Set `legal-consent.tamper_evidence_key` (from
  `LEGAL_CONSENT_TAMPER_KEY`, held outside the database) and each ledger row is hashed with
  HMAC-SHA-256 instead of a bare SHA-256, so an actor with only table-write access — who does not
  hold the secret — can no longer **re-chain** an edited row into a chain the verifier reports as
  intact. Unset keeps the legacy unkeyed hash; the secret must be fixed before the first chained row,
  because append-only rows cannot be re-keyed.

  **What keying does not close, stated plainly:** the chain root is still a public constant and each
  row stores only the link to its predecessor, never its own hash. So an attacker who can INSERT can
  still replace — not merely truncate — the newest row of any chain. (The other half, *fabricating a
  whole new chain* for a subject under a fresh token, is now caught: see the verifier entry below.) Keying raises the bar for editing existing history; it does not make the ledger
  unforgeable. Treat the append-only database trigger (and restricting INSERT to the application role)
  as the primary defense, and read `verify-ledger`'s "intact" as "no evidence of re-chaining", not as
  proof of authenticity.
- **The re-consent gate can return a deep-linked subject to where they were headed.** Opt-in via
  `legal-consent.routes.return_to_intended` (off by default): the enforcement middleware now stashes
  the intercepted URL as the intended target, and once a subject clears every outstanding document in
  the re-consent form they are redirected back to it, falling back to `legal-consent.routes.home`. A
  settings-page embed and a partially-completed gate never redirect, so existing behavior is
  unchanged unless you opt in.

### Changed

- **Registration rules, the displayed checklist and the recorded proof now resolve identically.**
  The validation rules came from the config registry while the checklist read published rows and the
  recorder fell back to the default-locale version of a mandatory document — three answers to one
  question. A registration could therefore require a checkbox for a document that was not published,
  omit a control whose acceptance was then recorded anyway, or record a version it never displayed.
  All three sides now use the recorder's resolution: configured keys intersected with the ACTIVE
  rows, with the default-locale fallback for mandatory documents only (a voluntary consent may never
  be required, Art. 7(4)). Two consequences worth knowing: the consent section is **dormant until you
  publish** — an unpublished document demands nothing — and a document's legal nature is read from
  the published row rather than the config entry, so a drifted `legal_basis` can no longer decide
  whether a checkbox is mandatory. The age-gate attestation is unaffected; it is about the person,
  not a document.
- **The append-only ledger models are no longer mass-assignable.** `LegalConsent`, `LegalNotice` and
  `LegalDocument` carried `$guarded = []`, so a consumer or extension writing
  `LegalConsent::create($request->all())` could forge or backdate a **fresh** proof row — the
  append-only guard only refuses mutation *after* insert, and a forgery is an insert. Nothing is
  mass-assignable now; the package writes through its own curated attribute arrays. If you wrote
  these rows directly, switch to `forceCreate()` / `forceFill()` — the deliberate, auditable door.
- **The consent banner no longer queries the database on every authenticated render.** It runs on
  every page (a Blade `@php` in the layout) and paid three uncached `legal_documents` lookups each
  time. Those lookups are global and publish-driven, so they now come from the publish-invalidated
  cache the package already maintains, with the announce/enforce window filtering done in memory — a
  render with nothing pending costs zero queries. The two per-subject folds are shared as well, so an
  open re-consent *and* deemed window no longer folds the subject's history twice.

### Fixed

- **The registration checklist now describes a form that can actually be submitted.** Two gaps:
  it listed every published document instead of intersecting with the configured registry — so a
  published-but-unregistered document rendered a checkbox that neither the rules validated nor the
  recorder wrote — and it omitted the Art. 8 age attestation entirely while the rules required it,
  which made a form built from the checklist alone impossible to submit. Both are fixed, and each
  item now exposes `field()` (`legal_{key}`, or the key itself for an attestation) so a consumer
  never has to guess the naming convention the rules validate against. `RegistrationChecklistItem`
  gained a nullable `type` (an attestation is about the person, not a document) and a `field` key in
  `toArray()`.
- **The accept-time guard now covers the acceptance sentence, not just the document body.**
  `content_hash` is taken over the text, but a re-consent form shows only `ui_wording` — the one
  sentence a subject reads before ticking — so a release that rewrote just that sentence slipped
  past the guard and was recorded as accepted. Capture and comparison both use
  `DefaultConsentManager::acceptanceFingerprint()` now (body hash folded with the sentence). A bare
  `content_hash` from a pre-0.5.0 caller is still accepted; it simply guards the body alone.
- **The re-consent form's proof inputs are no longer client-writable.** `$hashes` (the accept-time
  TOCTOU guard), `$locale` (which version gets frozen) and `$method` (recorded as HOW the subject
  agreed) were plain public Livewire properties, so a client could rewrite them at submit — defeating
  the guard, freezing another language's version, or planting a provenance that never happened. All
  three are `#[Locked]` now: server-set only.
- **A ticked mandatory checkbox can no longer record nothing.** The registration rules resolved
  documents against the app locale while the recorder fell back to `default_locale`, and the
  registration listener passed no locale at all — so an English app that kept the shipped
  `default_locale => 'de'` and published in `en` only demanded both checkboxes, passed validation,
  and wrote **no ledger row**: a consent the application believes it holds and cannot prove
  (Art. 7(1)). The recorder now resolves against the locale the subject actually saw, then the
  configured `fallback_locale` (which every registration path ignored until now), then the default —
  first hit wins, and a fallback is logged as a warning because the subject agreed to a text in a
  language they may not have been shown (the ledger row records which locale was frozen). A mandatory
  document that resolves in **no** locale of that chain now raises `UnrecordableConsentException`
  instead of being skipped silently. An optional consent still never falls back (Art. 7(4)).
- **`legal-consent:verify-ledger` now catches a forged consent planted as a new chain.** The walk
  groups by `subject_token` and restarts at the public genesis constant on every new one, while the
  consent gate reads a subject by id and never looks at the token — two different keys for one
  question. An attacker who could only `INSERT` exploited exactly that: invent a token nobody used,
  link it to genesis, and the ledger verified as intact while the gate counted the row as a real
  holding. No re-chaining, so keying the hash did not help. The verifier now also enforces the
  binding the token was always meant to have — one subject owns exactly one token, one token belongs
  to exactly one subject — and flags rows written with no token after chaining began, which the walk
  skipped entirely. The check is structural, so it works with or without a key and covers rows that
  predate both. Anonymized rows (erasure nulls the subject id on purpose) are exempt.
- **The verifier no longer claims the hash is unkeyed when it is keyed.** Its closing note was a
  fixed string; it now describes the mode actually in force.
- **One active document version per key is now guaranteed on MySQL and SQLite too.** PostgreSQL
  enforces it with a partial unique index; the other engines relied on `activate()`, which took no
  lock — so two concurrent publishes of the same document could each deactivate the other's
  predecessors and both end up active. Activation is now serialized behind a named lock per
  (tenant, key, locale); a row lock would not do, because a first publish has no rows to lock.
- **The enforceable-document cache no longer 500s under Laravel's default cache hardening.** The gate
  runs on every authenticated request through a cache of the active document set. It cached an Eloquent
  collection, which a serializing store (redis) reads back as an incomplete class when
  `cache.serializable_classes` is `false` — the shipped Laravel default — failing the method's return
  type on every cache hit, i.e. an app-wide 500. The cache now holds plain attribute rows and
  rehydrates them on read, and treats any non-row value as a miss.
- **The WireKit legal-text manager's "release all locales" confirmation now works against the required
  WireKit release.** Its confirm dialog was built with named title/description/confirm slots the
  installed `alert-dialog` (WireKit >= 2.13) does not read, so the trigger opened an empty dialog with
  no way to confirm the release. Rebuilt against the real `alert-dialog` sub-component API.
- **The re-consent affected-subject sweep no longer re-scans the whole document range per page.**
  `AffectedSubjectResolver` keyset-pages the subjects who must re-consent to a new major version. On
  PostgreSQL and SQLite it now issues a sargable ROW-VALUE seek `(subject_type, subject_id) > (…)`
  backed by a new composite index `legal_consents (document_key, locale, subject_type, subject_id)`,
  making the sweep linear — previously every page rebuilt a temporary B-tree and re-scanned the full
  range (quadratic, a term that survived the earlier move off `OFFSET`). On MySQL, whose optimizer
  will not range-scan the index for a row-value comparison, the sweep keeps the OR-form seek, where
  the same index cuts the cost from minutes to seconds at scale (still super-linear there). Run the
  new migration.
- **SQLite no longer nulls an append-only ledger row when its document is deleted.** The
  `legal_consents.document_id` foreign key's `ON DELETE SET NULL` was already dropped on PostgreSQL and
  MySQL (it fought the append-only guarantee) but had been left on SQLite; deleting a superseded document
  on a SQLite consumer with foreign keys enabled silently nulled the immutable row. The foreign key is
  now dropped on SQLite too. Run the new migration.
- **The re-consent form now confirms a recorded acceptance to assistive tech.** Like the settings
  component, it announces the result in an always-present status live region and moves focus to it, so
  a screen-reader user who completes a re-consent gate is no longer left without confirmation and with
  focus dropped to `<body>` (WCAG 4.1.3, 2.4.3).
- **The plain (non-WireKit) admin stubs are now localized.** The legal-text manager and editor stubs
  used hardcoded English while their WireKit variants were fully translated; a non-English deployment
  rendered English chrome with no `lang` marker (WCAG 3.1.2). They now use the shipped `ui.admin_*`
  keys, and the stale-source warning stays in the DOM so a mid-session staleness is announced.
- **A stuck sweep can no longer stay silent for a day.** The two hourly sweeps (`dispatch-notices`,
  `close-objection-windows`) now cap their overlap lock at 2 hours instead of the framework's 24-hour
  default, so a hung run self-clears — and the sweep resumes reporting its heartbeat — well before the
  next legally time-boxed check.
- **Documentation corrections.** The Configuration table now shows that `documents` ships
  pre-populated with an example `terms`/`privacy`/`newsletter` registry (it was documented as `[]`,
  which read as "author the whole registry yourself"); the admin screens now list the Livewire tags
  needed to mount them; a missing `cache.enforceable_ttl` row was added; the tamper-evidence summary
  now states its unkeyed-hash limits honestly (a re-chaining write-capable actor and a tail truncation
  are not caught); and the public `CONTRIBUTING.md` no longer tells contributors to run tooling that
  is not shipped to the public package.

## [0.4.0] - 2026-07-17

> **Breaking (0.x minor).** This release turns the legal texts from a read-only source into an
> admin-maintained, provable record. See [UPGRADE.md](UPGRADE.md) for the migration steps — new
> migrations to run, removed config keys, and removed source drivers.

### Changed

- **Legal texts are now maintained in the app and frozen when published.** A document can be
  authored and reviewed as a **draft** (`'source' => 'drafts'`), then released — and the released
  version becomes immutable proof: the exact sanitized bytes a subject is shown and the exact hash
  the ledger records are one text, because they are one row. Correcting a text is a new version,
  never an in-place edit. A database trigger (PostgreSQL, MySQL and SQLite) plus a model hook reject
  any edit to a published row's proof columns; a direct update now raises `LegalDocumentFrozenException`
  (through the model) or a database error (through raw SQL).
- **The publish gate moved into the resolver.** A document whose draft set is not release-ready can
  no longer be enforced by any path, including the console — the check is where the text is resolved,
  not in a wrapper a caller can skip.
- **The tenant column name is fixed to `tenant_id`.** The `tenancy.column` knob is gone; the column
  is the `TenantContext::COLUMN` constant. Apps that renamed it must rename the column back.

### Removed

- **`sources.database`** and its no-op driver — replaced by the draft store (`sources.drafts`).
- **`sources.cms`** and the closure-resolver path (`CmsResolver`, `ClosureCmsResolver`,
  `CmsAdapterDriver`) — replaced by the draft store and the admin editor.
- **`tenancy.column`** — the tenant column is now the fixed constant `tenant_id`.
- `Content\LegalDocumentManager` — renamed to `Content\LegalSourceRenderer` (`document()` →
  `renderSource()`), so the class name says it renders the *source*, not the published record.

### Fixed

- **The tamper-evidence chain no longer forks under concurrency.** Two consent appends for one
  subject could read the same chain tail and link to the same predecessor — a fork the verifier
  could only report as tampering, training operators to ignore a real alarm. A unique index on
  `(subject_token, prev_record_hash)` (migration `…_000012`) now makes the database reject the
  second writer, and the manager retries against the advanced tail so the loser chains on cleanly
  instead of failing. Proven on real PostgreSQL and MySQL, where the race actually occurs.
- **Enabling tamper-evidence on a subject that already had rows no longer reports a false break.**
  The first chained row was linking to the subject's last *unchained* row, but the verifier's walk
  begins each subject at genesis — so every such subject failed verification. The first chained row
  now starts at genesis, ignoring pre-feature unchained history (which was already unprotected).
- **The WireKit admin stubs now render.** The editor stub named a `<x-wirekit::button-group>` that
  does not exist (the component is `button.group`) and passed the draft body as a slot the editor
  component ignores, so an existing draft rendered empty; the manager stub named `table.heading` /
  `table.cell` (the components are `table.th` / `table.td`). Each is a hard exception the moment the
  view renders. Both stubs are rebuilt against the real components, seed the editor via `:value`, and
  are now render-verified against the installed WireKit — plus a real-browser suite drives the editor
  end to end.
- **The re-consent form now records the real acquisition method.** `ReConsentForm` always wrote its
  ledger row with `SettingsToggle`, mislabeling every gate-driven re-consent's provenance; it now
  takes a `$method` mount parameter (default `ReConsentGate`) so the recorded method matches how the
  consent was actually obtained.
- **The retention period is no longer a promise nothing kept.** `retention_after_end` defaults to
  three years and the docs described it as the point at which records are removed — but the sweep
  that removes them was never scheduled and, unlike the other two sweeps, reported no heartbeat. An
  app could read the config, believe retention was handled, and keep expired personal data forever
  with nothing failing. The sweep is now schedulable (`schedule.prune`), observable, and the README
  states plainly that it is off until you turn it on.
- **The WireKit views are now actually WireKit.** The `legal-consent-wirekit` stubs shipped
  invented `wk-*` CSS classes and TODO comments pointing at a `<wk:…>` tag syntax that has never
  existed in WireKit, and shipped no CSS — so publishing them produced unstyled output while the
  tag reported success. They are rebuilt from real `<x-wirekit::*>` components (callout, checkbox,
  badge, link, stack, heading, button) and inherit the app's theme.
- **The `legal-consent-wirekit` tag no longer skips the Livewire views.** It overrode only the
  three plain stubs, never `livewire/consent-settings` and `livewire/reconsent-form` — the views
  the `ConsentSettings` / `ReConsentForm` components actually render. A WireKit + Livewire app got
  unstyled reactive screens even with the tag set. Both are now covered.
- **A withdrawal now asks before it acts.** The WireKit settings view confirms the irreversible
  withdrawal through an alert-dialog; previously there was no confirmation at all.
- **The WireKit banner drives each deadline with WireKit's live `countdown`** (fed the absolute
  effective/objection instant, never a drifting day count), now that the component shipped in
  WireKit 2.13.0. The WireKit views require `pushery/wirekit` **≥ 2.13**, and a `WireKitViewsTest`
  renders every view against the installed package and fails on any component the release lacks —
  so a view can never again reach for a component the consumer cannot resolve (the bug that briefly
  shipped a develop-only `countdown` tag against WireKit 2.12).
- **The package no longer calls Laravel Foundation helpers it does not depend on.** `config_path()`,
  `database_path()`, `resource_path()` and `lang_path()` exist only in `laravel/framework`, while
  this package requires just focused `illuminate/*` components — so every call declared a
  dependency contract the package does not hold, and would fatal outside a full Laravel app. They
  now go through the `Illuminate\Contracts\Foundation\Application` methods, which
  `illuminate/contracts` genuinely provides. Behavior is identical.

  The worst offender was not in the service provider but in **`config/legal-consent.php`**, whose
  `sources.markdown.path` defaulted to `resource_path('legal')`. `mergeConfigFrom()` runs in
  `register()`, so that file is loaded on **every** app boot — the publishing calls it sat next to
  only ran under `runningInConsole()`. The key now defaults to `null` and the path is resolved at
  runtime. A `LeanDependencyContractTest` enforces the whole class from now on: this gap is
  invisible in development, because testbench pulls `laravel/framework` into the vendor tree and
  composer's `replace` map makes `illuminate/contracts` resolve to the framework's own copy.

### Added

- **`schedule.prune`** (default `false`) — auto-registers the daily retention sweep. It is off by
  default because it deletes, so an app upgrading into this version never silently starts erasing
  accumulated records. Turning it on is what makes `retention_after_end` an enforced period rather
  than a statement.
- `legal-consent:prune` now reports a `LegalConsentMonitor` heartbeat, like the other two sweeps —
  so an operator can alert on it having stopped. That matters most here: a dispatch that stops
  running leaves visibly missing mail, while a prune that stops running fails silently.
- `ui.withdraw_confirm_title`, `ui.withdraw_confirm_body` and `ui.cancel`, translated in all seven
  bundled locales.
- **A draft store for legal texts.** Documents set to `'source' => 'drafts'` are authored per
  locale, carry a review state, and are released as a set. A source-hash tracks when a reviewed
  translation has drifted from the text it was translated from (staleness), so a release cannot
  quietly ship an out-of-date locale.
- **`LegalDraftSaved` and `LegalDraftReviewed` events** — dispatched when a draft's text changes and
  when a human signs off on its exact bytes. Each carries an opaque actor string the consumer logs
  under its own retention policy; the package deliberately never stores the editor identity itself.
- **Two admin screens, opt-in and fail-closed**, shipped as publishable Blade stubs (plain and
  WireKit): a manager that releases every locale of a document atomically, and a per-locale editor.
  Both require a Gate ability named in `admin.ability` and return `404` when it is unset or denied —
  there is no ungated publish path. The editor sanitizes on store, so its preview is the exact bytes
  a publish freezes.
- **`Consent::published($key, $locale)`** — the one read path for a public legal page. It returns
  the frozen row's exact bytes and hash (or `null` before a locale is published), and never falls
  back to another locale, so the page a subject reads and the ledger's proof can never diverge.
- **`Consent::registrationChecklist($locale)`** — returns the consent controls a registration form
  must render as `Support\RegistrationChecklistItem` value objects, derived from what is actually
  published, so a form stops hardcoding its own checkbox list and can never block on a document that
  no longer exists or omit one that does. Each item's `required` follows the legal basis (a real
  consent is never required — Art. 7(4)), never a UI decision.
- **An AI-translation seam.** Bind `Contracts\LegalTextTranslator` to enable the editor's
  "Translate" action; unbound, it reports that no translator is configured. A machine translation is
  always produced unreviewed and must be reviewed by a human before it can be released.
- **`legal-consent:verify-documents`** — verifies every published row against its stored hash and
  flags notice-mode or wording-locale divergence, so tampering or drift is detectable from outside.
- **`admin.ability`**, **`sources.drafts`** and **`cache.enforceable_ttl`** configuration keys.
- **`UPGRADE.md`** — a migration guide for breaking releases, starting with `0.3.x → 0.4.0`.

## [0.3.0] - 2026-07-16

### Added

- **Change-class notice model.** A change to a legal text now carries a first-class notice mode
  — `SilentEditorial`, `InfoPush`, `DeemedConsent`, or `ActiveReconsent` — so it gets exactly the
  communication the law requires:
  - **Info-only changes** (`--info`): a material change that must be *announced* but requires no
    action and never blocks access — a payment-contract update under § 675g BGB, a material
    privacy-notice change, a reference-rate change. Delivered as a `LegalChangeInformational`
    notification ("no action required").
  - **Deemed consent** (`--deemed`): a minor/peripheral contract change where silence may bind,
    with an objection window and the § 308 Nr. 5 lit. b warning (`DeemedConsentNotice`). The new
    `legal-consent:close-objection-windows` command records a deemed acceptance once the window
    closes with no objection.
  - **Active re-consent** (`--active`, the successor to `--material`) keeps the existing
    hard-gated re-consent behavior.
- **Objection and free-termination recording** — `ConsentManager::object()` and `::terminate()`
  (with `ConsentObjected` / `ConsentTerminated` events and JSON + Livewire surfaces) so a
  subject's objection (§ 308 Nr. 5 / Art. 21) or free termination (§ 675g / § 327r) is provable.
- **Durable-medium delivery proof** — an append-only `legal_notices` table recording that a
  change notice was delivered to a subject, in what form, in which locale, with its exact
  content (CJEU C-375/15). `legal-consent:prune` covers it on the same retention rule as the
  consent ledger, so the proof honors storage limitation (Art. 5(1)(e)) without ever deleting
  the notice behind a subject's current standing.
- New public enum cases: `ConsentAction::Objected`, `::Terminated`, `::DeemedAccepted`, and
  `ConsentMethod::DeemedAcceptance`. They surface in the `action`/`method` columns, the JSON
  API, and the Art. 15 `history()` export — a consumer exhaustively `match`ing on either enum
  should add arms for them.
- New `SendsNoticeMail` contract, implemented by all three change notifications, so a custom
  notification can carry the mandatory-content self-check the delivery proof records.
- **Per-regime advance-notice periods** (`notice_periods` config) — a scheduled gating or deemed
  change is validated against the minimum lead for its regime, with a per-document override.
- Three banner variants via `ConsentBanner::forSubject()`: the re-consent countdown, the info-only
  heads-up, and the deemed-consent objection window. Copy for all of the above ships in the seven
  bundled locales.

### Fixed

- A material privacy-notice change is now announced without blocking access — a privacy notice is
  acknowledged, not gated, so it is published info-only and never traps the user (WP260 rev.01).
- A change that is neither editorial nor a re-consent is now actively communicated on a durable
  medium instead of taking effect silently.
- Deleting a superseded `legal_documents` row no longer breaks the consent ledger. The
  `legal_consents.document_id` foreign key's `ON DELETE SET NULL` collided with the append-only
  guarantee: on PostgreSQL the delete aborted, on MySQL it silently rewrote a ledger row that is
  promised to be immutable. The constraint is dropped (the column and its `document()` relation
  stay); every row already proves itself through its denormalized document snapshot. Present
  since 0.1.0 — apps on PostgreSQL or MySQL should run the new migration.

### Changed

- `legal-consent:dispatch-notices` now routes a due change to the notification matching its notice
  mode. `legal-consent:publish` gains `--info`, `--deemed`, `--active`, `--regime`, `--change-class`,
  `--objection-at`, `--offers-termination`, and `--keeps-unmodified`; `--material` remains as the
  alias of `--active`. All existing behavior, config, and the `requires_reconsent` column are
  preserved — the release is backward-compatible.

## [0.2.0] - 2026-07-13

### Added

- Translations for the user-facing strings (settings/banner UI, re-consent notifications, validation messages, acceptance wording) in five more locales — Spanish, French, Italian, Dutch, and Portuguese — bringing the shipped set to seven (de, en, es, fr, it, nl, pt). Each locale preserves the contract-vs-notice distinction (a privacy policy is acknowledged, never "consented to") and the pluralized grace-period countdown. The consuming app's document-locale set (`legal-consent.locales`) is unchanged and still defaults to `de`, `en`.

## [0.1.1] - 2026-07-11

### Fixed

- README PHP-version badge now uses the reliable `packagist/dependency-v` shields endpoint;
  the previous `packagist/php-v` route was rendering "not found".

## [0.1.0] - 2026-07-11

### Added

- Append-only consent ledger (`legal_documents` + `legal_consents`) with a polymorphic
  subject, denormalized proof snapshots, a portable append-only guard (app-layer plus
  Postgres/MySQL triggers), and one-active-version enforcement.
- `DocumentType` / `ConsentAction` / `ConsentMethod` enums separating contract acceptance,
  notice acknowledgement, and consent.
- Interchangeable content sources: Markdown files (default), database, and a foreign-CMS
  adapter, behind a render pipeline with a DOM-based HTML sanitizer.
- Versioning with content-hash change detection, human-classified materiality, and a
  `major_version` re-consent gate.
- `ConsentManager` + `HasLegalConsents` trait + `Consent` facade (record / accept /
  withdraw / outstanding / status / history), with server-side `ConsentContext`.
- `EnsureLegalConsent` middleware (redirect or `409 legal_consent_required`) and a
  non-blocking grace-period banner.
- Fortify-optional registration integration: a trait, a `Registered` listener, and an
  opt-in headless JSON API.
- Delayed-notice pipeline: a 60-day material lead-time invariant, the idempotent
  `legal-consent:dispatch-notices` sweep, the queued `ReconsentRequired` notification, an
  auto-registered hourly schedule, and a monitoring seam.
- Console commands: `publish`, `check-drift`, `dispatch-notices`, `prune`, `cache-flush`,
  `verify-ledger`.
- Optional tamper-evidence: an append-only, per-subject hash chain (`tamper_evidence`) with
  the `legal-consent:verify-ledger` audit command.
- Optional age gate (`age_gate`) — an Art. 8 DSGVO minimum-age attestation on registration.
- Optional multi-tenancy (`tenancy`) — per-tenant documents and consents via a `TenantContext`
  resolver, with cross-tenant admin sweeps.
- Optional reactive UI: opt-in Livewire components (`ReConsentForm`, `ConsentSettings`) that
  register only when Livewire is present, plus a WireKit-flavored stub variant.
- Multi-language completeness: fully localized UI stubs, a pluralized grace countdown, a
  consumed `fallback_locale`, and locale validation on publish.
- Publishable config, de/en translations, and optional framework-agnostic Blade UI stubs.

[Unreleased]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.70.0...HEAD
[0.70.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.69.1...v0.70.0
[0.69.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.69.0...v0.69.1
[0.69.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.68.0...v0.69.0
[0.68.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.67.0...v0.68.0
[0.67.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.66.0...v0.67.0
[0.66.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.65.0...v0.66.0
[0.65.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.64.0...v0.65.0
[0.64.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.63.1...v0.64.0
[0.63.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.63.0...v0.63.1
[0.63.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.62.1...v0.63.0
[0.62.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.62.0...v0.62.1
[0.62.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.61.0...v0.62.0
[0.61.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.60.2...v0.61.0
[0.60.2]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.60.1...v0.60.2
[0.60.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.60.0...v0.60.1
[0.60.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.59.0...v0.60.0
[0.59.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.58.0...v0.59.0
[0.58.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.57.0...v0.58.0
[0.57.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.56.1...v0.57.0
[0.56.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.56.0...v0.56.1
[0.56.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.55.0...v0.56.0
[0.55.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.54.0...v0.55.0
[0.54.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.53.0...v0.54.0
[0.53.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.52.1...v0.53.0
[0.52.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.52.0...v0.52.1
[0.52.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.51.0...v0.52.0
[0.51.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.50.0...v0.51.0
[0.50.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.49.0...v0.50.0
[0.49.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.48.0...v0.49.0
[0.48.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.47.0...v0.48.0
[0.47.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.46.0...v0.47.0
[0.46.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.45.0...v0.46.0
[0.45.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.44.0...v0.45.0
[0.44.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.43.1...v0.44.0
[0.43.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.43.0...v0.43.1
[0.43.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.42.4...v0.43.0
[0.42.4]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.42.3...v0.42.4
[0.42.3]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.42.2...v0.42.3
[0.42.2]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.42.1...v0.42.2
[0.42.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.42.0...v0.42.1
[0.42.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.41.2...v0.42.0
[0.41.2]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.41.1...v0.41.2
[0.41.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.41.0...v0.41.1
[0.41.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.40.0...v0.41.0
[0.40.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.39.0...v0.40.0
[0.39.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.38.0...v0.39.0
[0.38.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.37.0...v0.38.0
[0.37.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.36.1...v0.37.0
[0.36.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.36.0...v0.36.1
[0.36.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.35.0...v0.36.0
[0.35.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.34.0...v0.35.0
[0.34.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.33.0...v0.34.0
[0.33.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.32.0...v0.33.0
[0.32.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.31.0...v0.32.0
[0.31.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.30.0...v0.31.0
[0.30.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.29.0...v0.30.0
[0.29.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.28.0...v0.29.0
[0.28.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.27.0...v0.28.0
[0.27.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.26.2...v0.27.0
[0.26.2]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.26.1...v0.26.2
[0.26.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.26.0...v0.26.1
[0.26.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.25.3...v0.26.0
[0.25.3]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.25.2...v0.25.3
[0.25.2]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.25.1...v0.25.2
[0.25.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.25.0...v0.25.1
[0.25.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.24.0...v0.25.0
[0.24.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.23.0...v0.24.0
[0.23.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.22.0...v0.23.0
[0.22.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.21.0...v0.22.0
[0.21.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.20.0...v0.21.0
[0.20.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.19.0...v0.20.0
[0.19.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.18.0...v0.19.0
[0.18.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.17.0...v0.18.0
[0.17.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.16.1...v0.17.0
[0.16.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.16.0...v0.16.1
[0.16.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.15.0...v0.16.0
[0.15.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.14.0...v0.15.0
[0.14.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.13.0...v0.14.0
[0.13.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.12.0...v0.13.0
[0.12.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.11.0...v0.12.0
[0.11.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.10.0...v0.11.0
[0.10.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.9.0...v0.10.0
[0.9.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/pushery/legal-consent-for-laravel/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/pushery/legal-consent-for-laravel/releases/tag/v0.1.0
