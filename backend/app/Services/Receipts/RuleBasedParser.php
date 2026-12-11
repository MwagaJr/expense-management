<?php

namespace App\Services\Receipts;

/**
 * Reads the common fields of a receipt with patterns alone. Used when OpenAI is not configured or
 * not reachable, so receipt capture keeps working; results are labelled as such to the user.
 */
class RuleBasedParser
{
    private const AMOUNT = '(\d{1,3}(?:[, ]\d{3})+(?:\.\d{1,2})?|\d+[.,]\d{2}|\d+)';

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const CURRENCIES = [
        '/\b(TZS|TSHS?)\b|\bTSh\b/i' => 'TZS', '/\b(KES|KSHS?)\b/i' => 'KES', '/\bUGX\b/i' => 'UGX', '/\bEUR\b|€/iu' => 'EUR',
        '/\bGBP\b|£/iu' => 'GBP', '/\bZAR\b/i' => 'ZAR', '/\bUSD\b|\$/i' => 'USD',
    ];

    private const NOT_AN_ITEM = '/\b(sub\s*-?total|total|tax|vat|gst|change|cash|card|visa|mastercard|balance|amount|paid|tender|tel|phone|date|time|invoice|receipt|tin|vrn|qty|discount|service charge|net|rounding)\b/i';

    public function parse(string $text): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), fn ($l) => $l !== ''));

        return [
            'merchant' => $this->merchant($lines),
            'date' => $this->date($text),
            'receipt_number' => $this->receiptNumber($lines),
            'total' => $this->total($lines),
            'tax' => $this->tax($lines),
            'currency' => $this->currency($text),
            'items' => $this->items($lines),
        ];
    }

    private function merchant(array $lines): ?string
    {
        foreach (array_slice($lines, 0, 6) as $line) {
            $clean = trim(preg_replace('/[^\pL\pN &\'.,-]+/u', ' ', $line), " .,-\t");
            if (preg_match_all('/\pL/u', $clean) >= 4 && ! preg_match('/\b(receipt|invoice|welcome|tel|phone|date)\b|\bp\.?o\.? box\b/i', $clean)) {
                return mb_substr(preg_replace('/\s+/', ' ', $clean), 0, 255);
            }
        }

        return null;
    }

    private function date(string $text): ?string
    {
        $months = implode('|', array_keys(self::MONTHS));
        $found = match (true) {
            (bool) preg_match('/\b(20\d{2})[-\/.](\d{1,2})[-\/.](\d{1,2})\b/', $text, $m) => [$m[1], $m[2], $m[3]],
            (bool) preg_match("/\b(\d{1,2})(?:st|nd|rd|th)?[\s-]+($months)[a-z]*\.?,?[\s-]+(20\d{2})\b/i", $text, $m) => [$m[3], self::MONTHS[strtolower($m[2])], $m[1]],
            (bool) preg_match("/\b($months)[a-z]*\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(20\d{2})\b/i", $text, $m) => [$m[3], self::MONTHS[strtolower($m[1])], $m[2]],
            // Day first, unless that cannot be a date.
            (bool) preg_match('/\b(\d{1,2})[-\/.](\d{1,2})[-\/.](20\d{2}|\d{2})\b/', $text, $m) => (int) $m[2] > 12
                ? [strlen($m[3]) === 2 ? "20$m[3]" : $m[3], $m[1], $m[2]]
                : [strlen($m[3]) === 2 ? "20$m[3]" : $m[3], $m[2], $m[1]],
            default => null,
        };

        return $found && checkdate((int) $found[1], (int) $found[2], (int) $found[0]) ? sprintf('%04d-%02d-%02d', ...array_map('intval', $found)) : null;
    }

    private function receiptNumber(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/\b(?:receipt|invoice|inv|rcpt|bill|transaction|order|folio)\s*(?:no|num|number|nr|id)?\s*[.:#]+\s*#?\s*([A-Z0-9][A-Z0-9\/-]{2,30})/i', $line, $m) && preg_match('/\d/', $m[1])) {
                return $m[1];
            }
        }

        return null;
    }

    private function total(array $lines): ?string
    {
        // Strongest wording first. Within one wording the last match wins: totals come at the end.
        foreach (['/\b(grand total|total due|amount due|balance due|total amount|total payable)\b/i', '/(?<!sub)(?<!sub )(?<!sub-)\btotal\b(?!\s*(tax|vat|items|qty|discount|savings))/i', '/\b(amount|paid)\b/i'] as $pattern) {
            foreach (array_reverse($lines) as $line) {
                if (preg_match($pattern, $line) && ! preg_match('/sub\s*-?total|excl|before tax/i', $line) && ($amount = $this->lastAmount($line))) {
                    return $amount;
                }
            }
        }

        return null;
    }

    private function tax(array $lines): ?string
    {
        foreach (array_reverse($lines) as $line) {
            if (preg_match('/\b(vat|tax|gst)\b/i', $line) && ! preg_match('/\b(vat|tax)\s*(no|id|reg|number|invoice)\b|\b(tin|vrn)\b|excl|total.*incl|before tax/i', $line)) {
                $amount = $this->lastAmount(preg_replace('/\(?\d+(\.\d+)?\s*%\)?/', '', $line));
                if ($amount) {
                    return $amount;
                }
            }
        }

        return null;
    }

    private function currency(string $text): ?string
    {
        foreach (self::CURRENCIES as $pattern => $code) {
            if (preg_match($pattern, $text)) {
                return $code;
            }
        }

        return null;
    }

    private function items(array $lines): array
    {
        $items = [];
        foreach ($lines as $line) {
            if (preg_match('/sub\s*-?total|^\W*total\b/i', $line)) {
                break;
            }
            if (preg_match(self::NOT_AN_ITEM, $line)) {
                continue;
            }
            if (preg_match('/^(?:(\d{1,3})\s*(?:x|@)?\s+)?(.*\pL{3,}.*?)\s+[^\d\s]{0,4}\s*(\d{1,3}(?:,\d{3})+(?:\.\d{2})?|\d+\.\d{2})$/ui', $line, $m)) {
                $items[] = ['description' => trim($m[2], ' .:-'), 'quantity' => $m[1] !== '' ? (int) $m[1] : 1, 'amount' => $this->number($m[3])];
            }
        }

        return array_slice($items, 0, 30);
    }

    private function lastAmount(string $line): ?string
    {
        return preg_match_all('/(?<![\d.,])'.self::AMOUNT.'(?![\d%])/', $line, $m) ? $this->number(end($m[1])) : null;
    }

    private function number(string $raw): ?string
    {
        $raw = preg_match('/^\d+,\d{2}$/', $raw) ? str_replace(',', '.', $raw) : str_replace([',', ' '], '', $raw);

        return bccomp($raw, '0', 2) > 0 ? bcadd($raw, '0', 2) : null;
    }
}
