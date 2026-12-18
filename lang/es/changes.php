<?php

declare(strict_types=1);

// Labels for the per-version change description a notice carries.
//
// The six type labels are what a reader sees in front of each entry, so they have to be
// Unambiguous rather than short: `extended` and `added` look alike and are not — one widens what
// already applied, the other introduces something new, and only the first can take a choice away
// from a reader who takes it for the second. Informal register throughout, matching every other
// string this package ships.
return [
    'types' => [
        'added' => 'Nuevo',
        'removed' => 'Se elimina',
        'modified' => 'Modificado',
        'clarified' => 'Aclaración',
        'extended' => 'Ampliado',
        'restricted' => 'Restringido',
    ],

];
