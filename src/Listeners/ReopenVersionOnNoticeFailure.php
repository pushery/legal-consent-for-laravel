<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Listeners;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Events\NotificationFailed;
use Pushery\LegalConsent\Notifications\ChangeNotification;
use Pushery\LegalConsent\Support\NoticeAttempts;
use WeakMap;

/**
 * A notice that could not be delivered is still owed, so it is counted against its subject and the
 * version ({@see NoticeAttempts}), and that count puts the version back on the sweep while the
 * subject has attempts left.
 *
 * The dispatch watermark says "this version's audience has been handed to the queue", and that is
 * all a synchronous run can honestly claim. When the channel then throws, the alternative to this
 * listener is a stamped version nobody will look at again: the notice would sit undelivered with a
 * green scheduled run over it.
 *
 * The watermark stays as it is. A clear one says that the whole audience is still to be served, so
 * clearing it for one refused mail would have the next sweep write to every party that joined since
 * the last one as well. With the count alone, the next sweep serves the subjects whose notice came
 * to nothing, and none of them more than `notifications.max_attempts` times: an address the
 * transport refuses on every attempt is tried that often and then reported as unreachable on every
 * run. A failure that arrives while the sweep of the same version is still running is counted all
 * the same, and the sweep that follows picks it up.
 *
 * An installation that has not run migration 000032 yet has no such count. There the watermark is
 * cleared, and the next sweep serves every subject with no delivery on record.
 *
 * All of this is gated on the durable-medium proof being on: without it nothing says who was served,
 * so a version put back would go to its whole audience on every sweep for as long as the mail
 * configuration stays broken. With proof off the operator's repair is `legal-consent:renotify`, which
 * is what that command exists for.
 */
final class ReopenVersionOnNoticeFailure
{
    /**
     * The notices already counted. Laravel sends a clone per subject and channel, so each of them stands
     * for one send. Keyed weakly, so an entry goes when its notice does.
     *
     * @var WeakMap<ChangeNotification, true>
     */
    private WeakMap $counted;

    public function __construct()
    {
        $this->counted = new WeakMap;
    }

    public function handle(NotificationFailed $event): void
    {
        if ($event->channel !== 'mail') {
            return;
        }

        $this->record($event->notification, $event->notifiable);
    }

    /**
     * Count a notice that did not go out against its subject, which puts the version back on the
     * sweep while the subject has attempts left.
     *
     * Also called for a mail the channel skipped without an error, which fires `NotificationSent`
     * rather than `NotificationFailed` ({@see WriteNoticeDeliveryProof}), and for a mail held back
     * before the send from a mailer that delivers nowhere, which fires neither
     * ({@see CancelNoticeOnNonDeliveringMailer}).
     *
     * One send counts once. Inside `Event::defer()` Laravel asks the listeners of `NotificationSending`
     * only after the send, so the listener that would have held the notice back reports it as well as the
     * one that reads its delivery.
     *
     * @param  mixed  $notifiable  the notifiable of the failed notice, which Laravel hands over as any value
     */
    public function record(object $notification, mixed $notifiable): void
    {
        // A recipient that is no model, an address of `Notification::route()` for one, is no party
        // the sweep could serve, so there is nothing to count and no version to bring back for it.
        if (! $notification instanceof ChangeNotification || ! $notifiable instanceof Model) {
            return;
        }

        if (! filter_var(config('legal-consent.durable_medium.proof', true), FILTER_VALIDATE_BOOL)) {
            return;
        }

        $version = $notification->document;

        // An instance that says it has no row, because it was never saved or was deleted, is left
        // alone. Eloquent decides between an update and an insert by that flag, so the save below
        // would insert the version, and a refused mail would bring a deleted legal document back.
        if (! $version->exists) {
            return;
        }

        if (isset($this->counted[$notification])) {
            return;
        }

        $this->counted[$notification] = true;

        // The count brings the version back, for this subject alone.
        if (NoticeAttempts::failed($version, $notifiable) > 0) {
            return;
        }

        // Nothing stands for this failure, as where migration 000032 has not run, so the watermark is
        // cleared instead. One that is clear already stays so.
        //
        // `notified_at` is one of the columns that stay writable after publish — the content, the
        // version and the proof rows are untouched. `saveQuietly()` fires no model event, because a
        // watermark is not a change to the document itself.
        $version->forceFill(['notified_at' => null])->saveQuietly();
    }
}
