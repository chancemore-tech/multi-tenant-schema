<?php

declare(strict_types=1);

/**
 * ICD-10-CM format tests — run with:  php tests/test_icd10.php
 *
 * These cover normalize() and isValidFormat() only; resolve() needs the
 * database and is exercised through the application.
 */

require __DIR__ . '/../src/Icd10.php';

use Clinic\Icd10;

$passed = 0;
$failed = 0;

function check(string $description, bool $condition): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "  PASS  $description\n";
    } else {
        $failed++;
        echo "  FAIL  $description\n";
    }
}

echo "Icd10\n";

check('accepts a three-character code (I10)',        Icd10::isValidFormat('I10'));
check('accepts a dotted code (E11.9)',               Icd10::isValidFormat('E11.9'));
check('accepts a long dotted code (M54.50)',         Icd10::isValidFormat('M54.50'));
check('accepts a 7th-character code (S93.401A)',     Icd10::isValidFormat('S93.401A'));
check('rejects a leading digit (11.9)',              !Icd10::isValidFormat('11.9'));
check('rejects a bare letter pair (E1)',             !Icd10::isValidFormat('E1'));
check('rejects punctuation variants (E11-9)',        !Icd10::isValidFormat('E11-9'));
check('rejects an overlong tail (E11.12345)',        !Icd10::isValidFormat('E11.12345'));

check('normalizes lowercase and whitespace',         Icd10::normalize('  e11.9 ') === 'E11.9');
check('inserts the dot when omitted (E119)',         Icd10::normalize('e119') === 'E11.9');
check('inserts the dot in long codes (S93401A)',     Icd10::normalize('s93401a') === 'S93.401A');
check('leaves three-character codes alone (I10)',    Icd10::normalize('i10') === 'I10');
check('leaves already-dotted codes alone (M54.50)',  Icd10::normalize('M54.50') === 'M54.50');

echo "\n$passed passed, $failed failed\n";

exit($failed === 0 ? 0 : 1);
