<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;
use Pushery\LegalConsent\Models\LegalConsent;

/**
 * The first half of a double opt-in was recorded: somebody entered this subject for a voluntary
 * consent, and nobody has yet shown that whoever did so controls the address.
 *
 * **This is not an acceptance, and it deliberately does not fire `ConsentRecorded`.** That event
 * is what a consuming application provisions on — subscribes the address, enables the feature —
 * and doing any of it now would act on a declaration that is precisely not yet a valid consent
 * (§ 7 Abs. 2 UWG with Art. 7 DSGVO). Falling through to the shared default would have been the
 * silent version of that: the row would say "requested" while every listener heard "granted".
 *
 * What it is for is sending the confirmation mail. The package does not send it — it owns the
 * ledger, not the mailbox — so this is the seam: listen here, mail a signed link, and call
 * `Consent::confirm()` when it is followed.
 *
 * Dispatched once the transaction that wrote the row commits, so a listener never acts on a row
 * that was rolled back. A row written inside a transaction of the application's own is announced
 * when that transaction commits.
 */
final readonly class ConsentConfirmationRequested implements ShouldDispatchAfterCommit
{
    use SerializesModels;

    public function __construct(public LegalConsent $consent) {}
}
