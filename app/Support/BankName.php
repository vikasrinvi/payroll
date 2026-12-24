<?php

namespace App\Support;

/**
 * One name per bank for grouping ("HDFC Bank", "hdfc bank ltd" and IFSC HDFC0… are all HDFC),
 * so a report can list the employees of each bank together.
 */
class BankName
{
    /** First 4 letters of the IFSC => short bank name. */
    private const IFSC = [
        'HDFC' => 'HDFC', 'ICIC' => 'ICICI', 'SBIN' => 'SBI', 'PUNB' => 'PNB', 'BARB' => 'BOB', 'UTIB' => 'AXIS',
        'KKBK' => 'KOTAK', 'YESB' => 'YES', 'IBKL' => 'IDBI', 'IDFB' => 'IDFC FIRST', 'INDB' => 'INDUSIND',
        'CNRB' => 'CANARA', 'UBIN' => 'UNION', 'BKID' => 'BANK OF INDIA', 'CBIN' => 'CENTRAL BANK', 'IOBA' => 'IOB',
        'IDIB' => 'INDIAN BANK', 'MAHB' => 'BANK OF MAHARASHTRA', 'UCBA' => 'UCO', 'PSIB' => 'PUNJAB & SIND',
        'AUBL' => 'AU', 'FDRL' => 'FEDERAL', 'RATN' => 'RBL', 'BDBL' => 'BANDHAN',
    ];

    /** Words in a bank name => short bank name (checked when there is no IFSC). */
    private const NAMES = [
        'STATE BANK OF INDIA' => 'SBI', 'PUNJAB NATIONAL' => 'PNB', 'BANK OF BARODA' => 'BOB', 'IDFC' => 'IDFC FIRST',
        'HDFC' => 'HDFC', 'ICICI' => 'ICICI', 'AXIS' => 'AXIS', 'KOTAK' => 'KOTAK', 'SBI' => 'SBI', 'PNB' => 'PNB',
        'IDBI' => 'IDBI', 'INDUSIND' => 'INDUSIND', 'CANARA' => 'CANARA', 'UNION BANK' => 'UNION', 'YES BANK' => 'YES',
    ];

    public static function group(?string $name, ?string $ifsc): ?string
    {
        $prefix = strtoupper(substr(trim((string) $ifsc), 0, 4));
        if (isset(self::IFSC[$prefix])) {
            return self::IFSC[$prefix];
        }
        $clean = trim(preg_replace('/\s+/', ' ', strtoupper((string) $name)));
        if ($clean === '') {
            return null;
        }
        foreach (self::NAMES as $words => $short) {
            if (strpos($clean, $words) !== false) {
                return $short;
            }
        }

        return trim(preg_replace('/\b(BANK|LTD|LIMITED)\b\.?/', '', $clean)) ?: $clean;
    }
}
