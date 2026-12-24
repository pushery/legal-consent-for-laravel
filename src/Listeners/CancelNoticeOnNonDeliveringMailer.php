<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Listeners;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Log;
use Pushery\LegalConsent\Notifications\ChangeNotification;
use Pushery\LegalConsent\Support\TenantContext;
use Pushery\LegalConsent\Support\TransportDeliverability;
use Throwable;

/**
 * Holds a change notice back from a mailer that delivers it nowhere, and counts the attempt as failed.
 *
 * Laravel asks the listeners of `NotificationSending` before a channel sends, and a `false` from one of
 * them keeps the channel from sending. A notice whose mailer ends on the `log` or `array` transport,
 * directly or as a member of a `failover` or `roundrobin` mailer, is stopped here outside the tests
 * ({@see TransportDeliverability}), and the attempt counts as failed
 * ({@see ReopenVersionOnNoticeFailure::record()}): the subject is tried again, and once the attempts are
 * used up it is reported as unreachable.
 *
 * The notice is stopped before the send rather than counted as failed after it, because a list can
 * deliver: a `failover` mailer that puts `log` behind `smtp` sends through `smtp` while `smtp` works,
 * and a notice counted as failed after such a delivery would reach its subject again on every retry.
 *
 * In two cases Laravel does not ask before the send: a listener registered earlier returned a value, or
 * the send runs inside `Event::defer()`, which asks afterwards. {@see WriteNoticeDeliveryProof} deals
 * with a notice that went out that way.
 *
 * Only while the durable-medium proof is on, and only for a version that is saved. Without the proof
 * no failure is recorded and no version goes back on the sweep, and an unsaved version has no sweep to
 * go back on, so a notice held back there would never be sent at all.
 */
final readonly class CancelNoticeOnNonDeliveringMailer
{
    public function __construct(
        private TenantContext $tenant,
        private TransportDeliverability $transports,
        private ReopenVersionOnNoticeFailure $failures,
    ) {}

    /**
     * False keeps the mail channel from sending the notice. Null leaves the decision to the channel and
     * to the other listeners, which a value of any other kind would stop Laravel from asking.
     */
    public function handle(NotificationSending $event): ?false
    {
        if ($event->channel !== 'mail') {
            return null;
        }

        $notification = $event->notification;
        $subject = $event->notifiable;

        if (! $notification instanceof ChangeNotification || ! $subject instanceof Model) {
            return null;
        }

        if (! filter_var(config('legal-consent.durable_medium.proof', true), FILTER_VALIDATE_BOOL) || ! $notification->document->exists) {
            return null;
        }

        // While the application runs its tests every mailer counts as one that delivers, and the notice
        // is not rendered to learn which one it names.
        if (! $this->transports->judgesMailers()) {
            return null;
        }

        $tenantId = $notification->document->getAttribute(TenantContext::COLUMN);

        // Under the tenant of the version: reading the mailer renders the notice, and the notice
        // resolves its declarant as it renders, which a resolver of the application's own may do per
        // tenant.
        try {
            $mailer = $this->tenant->forTenant(is_string($tenantId) ? $tenantId : '', fn (): ?string => $this->transports->mailer($notification->toMail($subject)->mailer));
            $dropping = $this->transports->nonDeliveringTransports($mailer);
        } catch (Throwable) {
            // A notice that cannot be rendered, or whose mailer cannot be read, is left to the channel,
            // which meets the same failure inside the send and reports it through `NotificationFailed`,
            // where the attempt is counted. Thrown from here, the exception would leave the send before
            // that report.
            return null;
        }

        if ($dropping === []) {
            return null;
        }

        Log::warning('legal-consent: a change notice was held back from a mailer that delivers nowhere, and the attempt counts as failed', [
            'mailer' => $mailer,
            'transports' => $dropping,
            'notification' => $notification::class,
            'document_key' => $notification->document->key,
        ]);

        $this->failures->record($notification, $subject);

        return false;
    }
}
