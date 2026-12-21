<?php

declare(strict_types=1);

namespace Kommandhub\ChowdeckRelaySW\Client\Dto;

/**
 * Sender or recipient of a rider delivery (`source_contact` /
 * `destination_contact`). The rider calls this phone number.
 */
final class Contact
{
    public function __construct(
        public readonly string $name,
        public readonly string $phone,
        public readonly ?string $email = null,
        public readonly string $countryCode = 'NG',
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'phone' => self::localPhone($this->phone),
            'email' => $this->email,
            'country_code' => $this->countryCode,
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * Chowdeck documents 11 digit numbers but accepts anything, so a number
     * the rider cannot call would go unnoticed. Nigerian mobile numbers are
     * brought into that form; every other number is sent as entered.
     */
    private static function localPhone(string $phone): string
    {
        $compact = (string)preg_replace('/[^\d+]/', '', $phone);

        return preg_match('/^(?:(?:\+|00)?2340?|0)([789]\d{9})$/', $compact, $match) === 1 ? '0' . $match[1] : $phone;
    }
}
