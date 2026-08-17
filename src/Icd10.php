<?php

declare(strict_types=1);

namespace Clinic;

/**
 * ICD-10-CM code handling.
 *
 * Format only — this class validates that a string is shaped like an
 * ICD-10-CM code and normalizes it; whether the code exists is answered by
 * the icd10_codes reference table, and whether it is clinically appropriate
 * is the doctor's call, not the software's.
 */
final class Icd10
{
    /**
     * ICD-10-CM: a letter, two alphanumerics, then optionally a dot and one
     * to four further alphanumerics. E11.9, I10, M54.50, S93.401A.
     */
    private const FORMAT = '/^[A-Z][0-9A-Z]{2}(\.[0-9A-Z]{1,4})?$/';

    /** Uppercase, trim, and tolerate a missing dot ("E119" -> "E11.9"). */
    public static function normalize(string $raw): string
    {
        $code = strtoupper(trim($raw));

        // Insert the dot for users typing codes without punctuation, the way
        // billing staff often do. Only when it is unambiguous: no dot present
        // and more than three characters.
        if (!str_contains($code, '.') && strlen($code) > 3) {
            $code = substr($code, 0, 3) . '.' . substr($code, 3);
        }

        return $code;
    }

    public static function isValidFormat(string $code): bool
    {
        return preg_match(self::FORMAT, $code) === 1;
    }

    /**
     * Look codes up in the reference table (normalized first).
     *
     * @param array<int,string> $rawCodes
     * @return array{found:array<string,string>,unknown:array<int,string>}
     */
    public static function resolve(array $rawCodes): array
    {
        $normalized = [];

        foreach ($rawCodes as $raw) {
            $code = self::normalize($raw);

            if ($code !== '' && self::isValidFormat($code)) {
                $normalized[$code] = true;
            } elseif (trim($raw) !== '') {
                // Malformed entries surface as unknown rather than vanishing.
                $normalized[strtoupper(trim($raw))] = true;
            }
        }

        $codes = array_keys($normalized);

        if ($codes === []) {
            return ['found' => [], 'unknown' => []];
        }

        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $rows = Database::select(
            "SELECT code, description FROM icd10_codes WHERE code IN ($placeholders)",
            $codes
        );

        $found = [];

        foreach ($rows as $row) {
            $found[$row['code']] = $row['description'];
        }

        return [
            'found'   => $found,
            'unknown' => array_values(array_diff($codes, array_keys($found))),
        ];
    }
}
