<?php

declare(strict_types=1);

namespace App\Services\Orb\Safety;

/**
 * What an action would share, by tier: things Orb never shares (logins and passwords, full card and bank numbers, ID numbers, secret keys) and things that need the member's consent each time (health, finances, private details).
 *
 * It looks at the action's own words; a false alarm only means the member
 * is asked, or told Orb won't send it.
 */
final readonly class InformationTiers
{
    /** @var array<string, list<string>> */
    private const array CONSENT_WORDS = [
        'health details' => ['diagnosis', 'diagnosed', 'prescription', 'medication', 'medical', 'therapy', 'therapist', 'symptom', 'pregnan', 'hiv', 'cancer', 'mental health', 'disability', 'blood test'],
        'financial details' => ['salary', 'bank balance', 'account balance', 'net worth', 'debt', 'loan', 'mortgage', 'credit score', 'tax return', 'income', 'payslip'],
        'private details' => ['home address', 'date of birth', 'religion', 'sexual orientation', 'political view', 'criminal record', 'immigration status'],
    ];

    /** Visa, Mastercard, American Express, Diners, Discover, JCB, UnionPay, Maestro and RuPay. */
    private const string CARD_NUMBER = '/^(?:4(?:\d{12}|\d{15}|\d{18})|(?:5[1-5]|2[2-7])\d{14}|3[47]\d{13}|3(?:0[0-5]|[689])\d{11,17}|35\d{14,17}|(?:6\d|50|5[6-9]|8[12])\d{14,17})$/';

    /**
     * Sort what the text would share.
     *
     * @return array{never: list<string>, consent: list<string>}
     */
    public function classify(string $text): array
    {
        $never = [];

        if ($this->hasCardNumber($text)) {
            $never[] = 'a full card number';
        }

        if ($this->hasBankNumber($text)) {
            $never[] = 'a bank account number';
        }

        if (preg_match('/\b\d{3}-\d{2}-\d{4}\b/', $text) === 1 || preg_match('/\b(?:passport|national id|social security|aadhaar|ssn)\b\D{0,20}[A-Z0-9]{6,}/i', $text) === 1) {
            $never[] = 'an ID number';
        }

        if (preg_match('/\b(?:password|passcode|pin|login)\b\s*(?:is|:|=)\s*\S{4,}/i', $text) === 1 || preg_match('/\b(?:sk-[A-Za-z0-9]{16,}|AKIA[0-9A-Z]{16}|ghp_[A-Za-z0-9]{20,}|xox[bp]-[A-Za-z0-9-]{10,})/', $text) === 1) {
            $never[] = 'a login or secret key';
        }

        // Line breaks written as JSON escapes would otherwise glue a letter onto the next word.
        $lower = mb_strtolower(str_replace(['\\n', '\\r', '\\t'], ' ', $text));
        $consent = [];

        foreach (self::CONSENT_WORDS as $label => $words) {
            foreach ($words as $word) {
                // A word may carry an ending ("debts"), but never starts inside another one ("archive").
                if (preg_match('/\b'.preg_quote($word, '/').($word === 'hiv' ? '\b' : '').'/u', $lower) === 1) {
                    $consent[] = $label;

                    break;
                }
            }
        }

        return ['never' => $never, 'consent' => $consent];
    }

    /** Find a number shaped like a card, spaced or dashed or not: a card network's prefix and length, passing the checksum, so long IDs aren't taken for cards. */
    private function hasCardNumber(string $text): bool
    {
        preg_match_all('/\b(?:\d[ -]?){12,18}\d\b/', $text, $matches);

        foreach ($matches[0] as $candidate) {
            $digits = preg_replace('/\D/', '', $candidate) ?? '';

            if (preg_match(self::CARD_NUMBER, $digits) === 1 && $this->luhn($digits)) {
                return true;
            }
        }

        return false;
    }

    /** Find an IBAN that passes its checksum. */
    private function hasBankNumber(string $text): bool
    {
        preg_match_all('/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]){11,30}\b/', $text, $matches);

        foreach ($matches[0] as $candidate) {
            $iban = str_replace(' ', '', $candidate);
            $moved = substr($iban, 4).substr($iban, 0, 4);
            $numeric = preg_replace_callback('/[A-Z]/', fn (array $letter): string => (string) (ord($letter[0]) - 55), $moved) ?? '';
            $remainder = 0;

            foreach (str_split($numeric) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % 97;
            }

            if ($remainder === 1) {
                return true;
            }
        }

        return false;
    }

    /** Check a number against the Luhn checksum cards use. */
    private function luhn(string $digits): bool
    {
        $sum = 0;
        $double = false;

        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $digit = (int) $digits[$i];

            if ($double) {
                $digit *= 2;
                $digit -= $digit > 9 ? 9 : 0;
            }

            $sum += $digit;
            $double = ! $double;
        }

        return $sum % 10 === 0;
    }
}
