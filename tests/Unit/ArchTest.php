<?php

declare(strict_types=1);

arch('application code uses strict types')
    ->expect('App')
    ->toUseStrictTypes();

// CLAUDE.md section 6, rule 13: nothing is dumped or printed, which could leak
// NRCs, salaries or tokens.
arch('no debugging output is left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'var_export'])
    ->not->toBeUsed();

arch()->preset()->php();

arch()->preset()->security();
