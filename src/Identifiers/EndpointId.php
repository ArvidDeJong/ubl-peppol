<?php

declare(strict_types=1);

namespace Darvis\UblPeppol\Identifiers;

use Darvis\UblPeppol\CompanyRegistrationService;
use InvalidArgumentException;

/**
 * The electronic address of a party (BT-34 for the seller, BT-49 for the buyer): an identifier
 * with the Electronic Address Scheme (EAS) it belongs to, ready for addAccountingSupplierParty()
 * and addAccountingCustomerParty().
 *
 * Every factory checks the value against the format rule PEPPOL runs on its scheme and throws when
 * it does not fit. Nothing is padded, cut or made up: a receiver books the endpoint as the identity
 * of the party, so a number that only looks right is worse than no document.
 *
 * The scheme codes are those of the EAS code list of PEPPOL BIS Billing 3.0, release May 2026:
 * https://docs.peppol.eu/poacc/billing/3.0/codelist/eas/
 */
final class EndpointId
{
    /**
     * Every code of the EAS code list, as the official Schematron checks it (PEPPOL-EN16931-CL008).
     *
     * @var list<string>
     */
    public const SCHEMES = [
        '0002', '0007', '0009', '0060', '0088', '0096', '0097', '0106', '0130', '0135', '0142', '0151',
        '0183', '0184', '0188', '0190', '0191', '0192', '0195', '0196', '0198', '0199', '0200', '0201',
        '0204', '0208', '0209', '0210', '0211', '0216', '0218', '0221', '0225', '0230', '0235', '0240',
        '0242', '0244', '0245', '0246', '0248', '9910', '9913', '9914', '9915', '9918', '9919', '9920',
        '9922', '9923', '9924', '9925', '9926', '9927', '9928', '9929', '9930', '9931', '9932', '9933',
        '9934', '9935', '9936', '9937', '9938', '9939', '9940', '9941', '9942', '9943', '9944', '9945',
        '9946', '9947', '9948', '9949', '9950', '9951', '9952', '9953', '9957', '9959',
    ];

    /**
     * The EAS scheme of the VAT number of a country, keyed by ISO 3166 country code: the codes the
     * EAS code list names "<country> VAT number".
     *
     * @var array<string, string>
     */
    public const VAT_SCHEMES = [
        'AD' => '9922', 'AL' => '9923', 'AT' => '9914', 'BA' => '9924', 'BE' => '9925', 'BG' => '9926',
        'CH' => '9927', 'CY' => '9928', 'CZ' => '9929', 'DE' => '9930', 'EE' => '9931', 'FR' => '9957',
        'GB' => '9932', 'GR' => '9933', 'HR' => '9934', 'HU' => '9910', 'IE' => '9935', 'LI' => '9936',
        'LT' => '9937', 'LU' => '9938', 'LV' => '9939', 'MC' => '9940', 'ME' => '9941', 'MK' => '9942',
        'MT' => '9943', 'NL' => '9944', 'PL' => '9945', 'PT' => '9946', 'RO' => '9947', 'RS' => '9948',
        'SI' => '9949', 'SK' => '9950', 'SM' => '9951', 'TR' => '9952', 'VA' => '9953',
    ];

    /** Dutch KvK number (Kamer van Koophandel), 8 digits (PEPPOL-COMMON-R054). */
    public const SCHEME_KVK = '0106';

    /** Dutch government organisation (OIN), 20 digits (PEPPOL-COMMON-R055). */
    public const SCHEME_OIN = '0190';

    /** Belgian enterprise number (ondernemingsnummer, KBO), 10 digits with mod 97 (PEPPOL-COMMON-R043). */
    public const SCHEME_BE_ENTERPRISE = '0208';

    /** GS1 Global Location Number, with a GS1 check digit (PEPPOL-COMMON-R040). */
    public const SCHEME_GLN = '0088';

    public function __construct(public readonly string $id, public readonly string $schemeId)
    {
        if (trim($id) === '') {
            throw new InvalidArgumentException('An endpoint id cannot be empty (PEPPOL-EN16931-R010, PEPPOL-EN16931-R020).');
        }

        if (! in_array($schemeId, self::SCHEMES, true)) {
            throw new InvalidArgumentException("Endpoint scheme '{$schemeId}' is not in the EAS code list (PEPPOL-EN16931-CL008).");
        }
    }

    /**
     * A Dutch KvK number under scheme 0106. Spaces and dots are removed; anything but 8 digits
     * throws (PEPPOL-COMMON-R054).
     */
    public static function kvk(string $number): self
    {
        $digits = self::clean($number);

        if (preg_match('/^[0-9]{8}$/', $digits) !== 1) {
            throw new InvalidArgumentException("'{$number}' is not a KvK number: it must be 8 digits (PEPPOL-COMMON-R054).");
        }

        return new self($digits, self::SCHEME_KVK);
    }

    /**
     * A Dutch government organisation number under scheme 0190: 20 digits (PEPPOL-COMMON-R055).
     */
    public static function oin(string $number): self
    {
        $digits = self::clean($number);

        if (preg_match('/^[0-9]{20}$/', $digits) !== 1) {
            throw new InvalidArgumentException("'{$number}' is not an OIN: it must be 20 digits (PEPPOL-COMMON-R055).");
        }

        return new self($digits, self::SCHEME_OIN);
    }

    /**
     * A Belgian enterprise number under scheme 0208. A BE prefix and the leading zero of an old
     * 9 digit number are handled; the number must pass the mod 97 check (PEPPOL-COMMON-R043).
     */
    public static function belgianEnterpriseNumber(string $number): self
    {
        $digits = preg_replace('/^BE/i', '', self::clean($number)) ?? '';

        if (preg_match('/^[0-9]{9}$/', $digits) === 1) {
            $digits = '0'.$digits;
        }

        if (! (new CompanyRegistrationService)->validate($digits, 'BE')['valid']) {
            throw new InvalidArgumentException("'{$number}' is not a Belgian enterprise number: it must be 10 digits that pass the mod 97 check (PEPPOL-COMMON-R043).");
        }

        return new self($digits, self::SCHEME_BE_ENTERPRISE);
    }

    /**
     * A GS1 Global Location Number under scheme 0088: digits with a valid GS1 check digit
     * (PEPPOL-COMMON-R040).
     */
    public static function gln(string $number): self
    {
        $digits = self::clean($number);

        if (preg_match('/^[0-9]{2,}$/', $digits) !== 1 || ! self::hasValidGs1CheckDigit($digits)) {
            throw new InvalidArgumentException("'{$number}' is not a GLN: its GS1 check digit does not match (PEPPOL-COMMON-R040).");
        }

        return new self($digits, self::SCHEME_GLN);
    }

    /**
     * A VAT number under the VAT scheme of its country (9944 for the Netherlands, 9925 for Belgium,
     * 9930 for Germany and so on), with its country prefix (EL for Greece). A Dutch number must have
     * the form NL123456789B12 (PEPPOL-COMMON-R056-1).
     */
    public static function vat(string $number, string $country): self
    {
        $country = strtoupper(trim($country));
        $scheme = self::VAT_SCHEMES[$country] ?? null;

        if ($scheme === null) {
            throw new InvalidArgumentException("The EAS code list has no VAT scheme for country '{$country}' (PEPPOL-EN16931-CL008).");
        }

        $prefix = $country === 'GR' ? 'EL' : $country;
        $vat = strtoupper(self::clean($number));

        if (! str_starts_with($vat, $prefix)) {
            $vat = $prefix.$vat;
        }

        if ($country === 'NL' && preg_match('/^NL[0-9]{9}B[0-9]{2}$/', $vat) !== 1) {
            throw new InvalidArgumentException("'{$number}' is not a Dutch VAT number: it must have the form NL123456789B12 (PEPPOL-COMMON-R056-1).");
        }

        if (preg_match('/^'.$prefix.'[0-9A-Z]{2,13}$/', $vat) !== 1) {
            throw new InvalidArgumentException("'{$number}' is not a VAT number of {$country}.");
        }

        return new self($vat, $scheme);
    }

    /**
     * The best electronic address for a party in this country from what is known of it, without
     * making anything up. Tried in this order, the first valid one wins:
     *
     * 1. the company registration: the KvK number for the Netherlands (0106), the enterprise number
     *    for Belgium (0208), which for Belgium is also read from the VAT number;
     * 2. the VAT number under the VAT scheme of the country;
     * 3. the GLN (0088).
     *
     * Throws when none of them is valid, naming what was given and why it did not fit.
     */
    public static function for(string $country, ?string $registration = null, ?string $vat = null, ?string $gln = null): self
    {
        $endpoint = self::tryFor($country, $registration, $vat, $gln, $reasons);

        if ($endpoint === null) {
            $why = $reasons === []
                ? 'no company registration, VAT number or GLN was given'
                : implode('; ', array_map(fn (string $reason): string => rtrim($reason, '.'), $reasons));

            throw new InvalidArgumentException("No valid electronic address for a party in {$country} (PEPPOL-EN16931-R010, PEPPOL-EN16931-R020): {$why}.");
        }

        return $endpoint;
    }

    /**
     * Like for(), but returns null instead of throwing. $reasons receives why each given value
     * did not fit.
     *
     * @param  list<string>|null  $reasons
     *
     * @param-out list<string> $reasons
     */
    public static function tryFor(string $country, ?string $registration = null, ?string $vat = null, ?string $gln = null, ?array &$reasons = null): ?self
    {
        $country = strtoupper(trim($country));
        $reasons = [];

        $attempts = [];

        if (self::filled($registration)) {
            $attempts[] = match ($country) {
                'NL' => fn () => self::kvk((string) $registration),
                'BE' => fn () => self::belgianEnterpriseNumber((string) $registration),
                default => null,
            };
        }

        if (self::filled($vat)) {
            // A Belgian VAT number is BE followed by the enterprise number, so it gets the same
            // check; scheme 0208 is the one Belgian receivers register under.
            $attempts[] = $country === 'BE'
                ? fn () => self::belgianEnterpriseNumber((string) $vat)
                : fn () => self::vat((string) $vat, $country);
        }

        if (self::filled($gln)) {
            $attempts[] = fn () => self::gln((string) $gln);
        }

        foreach (array_filter($attempts) as $attempt) {
            try {
                return $attempt();
            } catch (InvalidArgumentException $e) {
                $reasons[] = $e->getMessage();
            }
        }

        return null;
    }

    /**
     * The GS1 check digit: from the right, the digits before the check digit are weighted 3, 1,
     * 3, 1 and so on, and the check digit tops their sum up to a multiple of 10.
     */
    private static function hasValidGs1CheckDigit(string $digits): bool
    {
        $body = strrev(substr($digits, 0, -1));
        $sum = 0;

        for ($i = 0, $length = strlen($body); $i < $length; $i++) {
            $sum += (int) $body[$i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - ($sum % 10)) % 10 === (int) substr($digits, -1);
    }

    private static function clean(string $value): string
    {
        return preg_replace('/[\s.\-]/', '', trim($value)) ?? '';
    }

    private static function filled(?string $value): bool
    {
        return $value !== null && trim($value) !== '';
    }
}
