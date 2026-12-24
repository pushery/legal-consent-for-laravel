<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Console\Concerns;

use Pushery\LegalConsent\Models\LegalDocument;
use Pushery\LegalConsent\Support\TenantContext;

/**
 * How a command that goes through the versions of every tenant names one of them.
 */
trait NamesAVersion
{
    /** Key, version and locale, and the tenant when the version belongs to one. */
    private function label(LegalDocument $version): string
    {
        $tenant = $version->getAttribute(TenantContext::COLUMN);
        $tenant = is_string($tenant) || is_int($tenant) ? (string) $tenant : '';

        return $tenant === ''
            ? "{$version->key} {$version->version} ({$version->locale})"
            : "{$version->key} {$version->version} ({$version->locale}, tenant {$tenant})";
    }
}
