<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use BackedEnum;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ConfigurationUrlParser;
use InvalidArgumentException;
use Stringable;
use UnitEnum;

/**
 * Can the mailer a change notice goes out on put the message on the wire? A notice is sent, and its
 * delivery proved, only over a mailer that can.
 *
 * The `log` and `array` transports accept a message and deliver it nowhere: `log` writes it into the
 * application log, `array` keeps it in memory. Both hand the mail channel the message back as sent,
 * which is their correct behavior and not a fault. Over either of them a proof row would say a notice
 * went out that never left the server, in a row nobody can correct, and
 * `legal-consent:close-objection-windows` would bind its subject by silence. Laravel's own
 * `config/mail.php` reads `env('MAIL_MAILER', 'log')`, so an application reaches that state by
 * configuring nothing.
 *
 * A `failover` or `roundrobin` mailer is resolved into its members rather than judged by its own
 * name. The message the mail channel hands back does not say which member sent it, so a list with a
 * member that delivers nowhere counts as one that delivers nowhere: a proof written over it would
 * certify the log on the day the member before it fails.
 *
 * The transport is read the way Laravel's mail manager reads it. A legacy `mail.driver` stands for
 * every mailer, as it does in the manager, and the scheme of a mailer's `url` names its transport.
 *
 * While the application runs its tests, every mailer counts as one that delivers. Laravel's own
 * `phpunit.xml` sets `MAIL_MAILER` to `array` on purpose, and a test that sends a notice and reads its
 * proof row is about the notice, not about the mailer.
 *
 * A mailer that is not configured is not reported. Laravel throws when the notice is sent, the attempt
 * counts as failed through `NotificationFailed`, and that trail is the honest outcome. A mailer whose
 * transport is `null` is left alone for the same reason: Laravel registers no transport by that name,
 * and the send throws.
 */
final readonly class TransportDeliverability
{
    /** The transports that accept a message and deliver it nowhere. */
    private const array NON_DELIVERING = ['log', 'array'];

    /** The transports that are a list of other mailers rather than a destination. */
    private const array FAN_OUT = ['failover', 'roundrobin'];

    public function __construct(
        private Application $app,
        private Config $config,
    ) {}

    /**
     * The mailer a notice is sent through: the one its message names, an enum by its value or its
     * name, and otherwise the default one, read as Laravel's mail manager reads it: a legacy
     * `mail.driver` first, then `mail.default`. Null when none of them names a mailer.
     *
     * @param  mixed  $named  what the message names: Laravel declares a string there and checks
     *                        nothing, so a notice of the application's own may set an enum or nothing
     */
    public function mailer(mixed $named): ?string
    {
        $name = match (true) {
            $named instanceof BackedEnum => $named->value,
            $named instanceof UnitEnum => $named->name,
            default => $named,
        };

        if (is_string($name) && $name !== '') {
            return $name;
        }

        $default = $this->legacyDriver() ?? $this->config->get('mail.default');

        return is_string($default) && $default !== '' ? $default : null;
    }

    /**
     * Whether a mailer is judged at all. Not while the application runs its tests, where every mailer
     * counts as one that delivers, so a caller there need not render a notice to learn its mailer.
     */
    public function judgesMailers(): bool
    {
        return ! $this->app->runningUnitTests();
    }

    /**
     * Whether a legacy `mail.driver` stands for every mailer. Laravel then leaves `mail.default`
     * unread, so advice to change `MAIL_MAILER` alone would change nothing. The driver names the
     * transport only where no `mail.url` beside it names one.
     */
    public function legacyDriverDecides(): bool
    {
        return $this->legacyDriver() !== null;
    }

    /**
     * The transports the mailer reaches that deliver nowhere, each named once, in configuration order.
     *
     * Empty for a mailer that delivers, for one that is not configured, and while the application runs
     * its tests.
     *
     * @param  mixed  $named  what the message names, read as {@see mailer()} reads it
     * @return list<string>
     */
    public function nonDeliveringTransports(mixed $named): array
    {
        if (! $this->judgesMailers()) {
            return [];
        }

        return array_values(array_unique(array_intersect($this->reached($named), self::NON_DELIVERING)));
    }

    /**
     * Whether a message the mailer took may have arrived: it reaches a transport that delivers, alone or
     * beside others that do not. A `failover` mailer that puts `log` behind `smtp` is such a list, and
     * `log` alone is not.
     *
     * True while the application runs its tests, where every mailer counts as one that delivers.
     *
     * @param  mixed  $named  what the message names, read as {@see mailer()} reads it
     */
    public function mayDeliver(mixed $named): bool
    {
        return ! $this->judgesMailers() || array_diff($this->reached($named), self::NON_DELIVERING) !== [];
    }

    /**
     * The mailer the change notices go out on, with the transports it reaches that deliver to nobody, or
     * null when it reaches none, and when no notice goes out by mail.
     *
     * The mailer read is the default one, which the shipped notices send through. A notice class of the
     * application's own may name another in `toMail()`, which only a rendered notice reveals, and the
     * listener that holds a notice back reads that one before it is sent.
     *
     * @return array{0: string, 1: list<string>}|null the mailer and those transports, in configured order
     */
    public function nonDeliveringNoticeMailer(): ?array
    {
        $configured = $this->config->get('legal-consent.notifications.channels', ['mail', 'database']);
        $channels = is_array($configured) ? array_values(array_filter($configured, is_string(...))) : [];

        // An empty or unreadable list sends on the package's defaults, `mail` among them, the same
        // fallback `ChangeNotification::via()` applies.
        if ($channels !== [] && ! in_array('mail', $channels, true)) {
            return null;
        }

        $mailer = $this->mailer(null);
        $dropping = $this->nonDeliveringTransports(null);

        return $mailer === null || $dropping === [] ? null : [$mailer, $dropping];
    }

    /**
     * Every transport the mailer reaches, in configuration order, and none where no mailer is named.
     *
     * @param  mixed  $named  what the message names, read as {@see mailer()} reads it
     * @return list<string>
     */
    private function reached(mixed $named): array
    {
        $mailer = $this->mailer($named);

        return $mailer === null ? [] : $this->resolve($mailer, [], false);
    }

    /**
     * @param  list<string>  $seen  the mailers already on the path, so a `failover` that names itself
     *                              ends rather than recursing until the stack runs out
     * @param  bool  $member  whether the mailer is read as a member of a list, which under a legacy
     *                        `mail.driver` the manager builds with its own name as its transport
     * @return list<string>
     */
    private function resolve(string $mailer, array $seen, bool $member): array
    {
        if (in_array($mailer, $seen, true)) {
            return [];
        }

        $seen[] = $mailer;
        $config = $this->configOf($mailer);

        if ($config === null) {
            return [];
        }

        $legacy = $this->legacyDriver();
        $transport = $member && $legacy !== null ? $mailer : ($config['transport'] ?? $legacy);

        if (! in_array($transport, self::FAN_OUT, true)) {
            // A mailer whose entry names no transport reaches none, and the send throws.
            return is_string($transport) ? [$transport] : [];
        }

        $members = $config['mailers'] ?? null;
        $reached = [];

        foreach (is_array($members) ? $members : [] as $next) {
            if (is_string($next) && $next !== '') {
                $reached = [...$reached, ...$this->resolve($next, $seen, true)];
            }
        }

        return $reached;
    }

    /**
     * The configuration the mail manager builds the mailer from: the whole `mail` block under a legacy
     * `mail.driver`, the mailer's own entry otherwise, and the transport the scheme of its `url` names
     * where it has one. Null for a mailer that is not configured, and for a `url` Laravel cannot read,
     * which makes the send throw.
     *
     * @return array<array-key, mixed>|null
     */
    private function configOf(string $mailer): ?array
    {
        $config = $this->legacyDriver() !== null
            ? $this->config->get('mail')
            : $this->config->get("mail.mailers.{$mailer}");

        if (! is_array($config) || ! isset($config['url'])) {
            return is_array($config) ? $config : null;
        }

        $url = $this->urlAsText($config['url']);

        if ($url === null) {
            return null;
        }

        $keyed = [];

        foreach ($config as $key => $value) {
            if (is_string($key)) {
                $keyed[$key] = $value;
            }
        }

        try {
            $parsed = new ConfigurationUrlParser()->parseConfiguration([...$keyed, 'url' => $url]);
        } catch (InvalidArgumentException) {
            return null;
        }

        return [...$config, ...$parsed, 'transport' => $parsed['driver'] ?? null];
    }

    /**
     * A `url` as the text Laravel's parser reads in it, which is empty where it passes over the value, as over `false`.
     * Null where it cannot read the value, such as a list.
     *
     * @param  mixed  $url  what the configuration holds, a text in all but the rarest case
     */
    private function urlAsText(mixed $url): ?string
    {
        return match (true) {
            is_scalar($url), $url instanceof Stringable => (string) $url,
            default => $url === [] ? '' : null,
        };
    }

    /** A legacy `mail.driver`, which Laravel's mail manager reads before every other mail setting. */
    private function legacyDriver(): ?string
    {
        $driver = $this->config->get('mail.driver');

        return is_string($driver) && $driver !== '' ? $driver : null;
    }
}
