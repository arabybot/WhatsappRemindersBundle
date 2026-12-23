<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\Reminder;

/**
 * A phone number as WhatsApp wants it: the country code first, and digits only.
 */
final class Number
{
    /**
     * @return string|null null when it is not a full number, such as one that starts with a 0 instead of the country code
     */
    public static function read(string $written): ?string
    {
        $digits = [];

        foreach (['٠١٢٣٤٥٦٧٨٩', '۰۱۲۳۴۵۶۷۸۹'] as $row) {
            foreach (mb_str_split($row) as $value => $digit) {
                $digits[$digit] = (string) $value;
            }
        }

        $number = strtr($written, $digits);

        if (preg_match('/\pL/u', $number) !== 0) {
            return null;
        }

        $number = (string) preg_replace('/^00/', '', (string) preg_replace('/\D+/', '', $number));

        return preg_match('/^[1-9]\d{7,14}$/', $number) === 1 ? $number : null;
    }

    /**
     * For the log: enough to recognise a number, not enough to use it.
     */
    public static function hidden(string $number): string
    {
        return substr($number, 0, 3) . '…' . substr($number, -2);
    }
}
