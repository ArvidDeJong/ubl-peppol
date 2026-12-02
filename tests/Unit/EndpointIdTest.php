<?php

declare(strict_types=1);

use Darvis\UblPeppol\Identifiers\EndpointId;

/**
 * The electronic address (BT-34, BT-49) and the format rule PEPPOL runs on each scheme. Every
 * refusal names the rule, so a host app never has to guess why a party has no endpoint.
 */

// 0106, Dutch KvK number (PEPPOL-COMMON-R054)

it('accepts a KvK number of 8 digits and removes spaces and dots (PEPPOL-COMMON-R054)', function () {
    $endpoint = EndpointId::kvk('1234 56.78');

    expect($endpoint->id)->toBe('12345678')
        ->and($endpoint->schemeId)->toBe('0106');
});

it('refuses a KvK number that is not 8 digits instead of padding or cutting it (PEPPOL-COMMON-R054)', function (string $number) {
    expect(fn () => EndpointId::kvk($number))->toThrow(InvalidArgumentException::class, 'PEPPOL-COMMON-R054');
})->with(['1234567', '123456789', '000012345678', 'ABCDEFGH', '']);

// 0190, Dutch OIN (PEPPOL-COMMON-R055)

it('accepts an OIN of 20 digits and refuses a shorter one (PEPPOL-COMMON-R055)', function () {
    expect(EndpointId::oin('00000001234567890000')->schemeId)->toBe('0190')
        ->and(fn () => EndpointId::oin('1234567890'))->toThrow(InvalidArgumentException::class, 'PEPPOL-COMMON-R055');
});

// 0208, Belgian enterprise number (PEPPOL-COMMON-R043)

it('accepts a Belgian enterprise number with a BE prefix, dots or the old 9 digits (PEPPOL-COMMON-R043)', function (string $number) {
    $endpoint = EndpointId::belgianEnterpriseNumber($number);

    expect($endpoint->id)->toBe('0681845662')
        ->and($endpoint->schemeId)->toBe('0208');
})->with(['0681845662', 'BE0681845662', '0681.845.662', '681845662']);

it('refuses a Belgian enterprise number that fails the mod 97 check instead of making one up (PEPPOL-COMMON-R043)', function () {
    expect(fn () => EndpointId::belgianEnterpriseNumber('0681845663'))
        ->toThrow(InvalidArgumentException::class, 'PEPPOL-COMMON-R043');
});

// 0088, GLN (PEPPOL-COMMON-R040)

it('accepts a GLN with a valid GS1 check digit and refuses a wrong one (PEPPOL-COMMON-R040)', function () {
    expect(EndpointId::gln('8712345678906')->schemeId)->toBe('0088')
        ->and(fn () => EndpointId::gln('8712345678907'))->toThrow(InvalidArgumentException::class, 'PEPPOL-COMMON-R040');
});

// VAT schemes of the EAS code list

it('puts a VAT number under the VAT scheme of its country, with the country prefix', function (string $vat, string $country, string $id, string $scheme) {
    $endpoint = EndpointId::vat($vat, $country);

    expect($endpoint->id)->toBe($id)
        ->and($endpoint->schemeId)->toBe($scheme);
})->with([
    'Netherlands' => ['NL123456789B01', 'NL', 'NL123456789B01', '9944'],
    'without prefix' => ['123456789B01', 'NL', 'NL123456789B01', '9944'],
    'Germany' => ['DE 123 456 789', 'DE', 'DE123456789', '9930'],
    'France' => ['FR12345678901', 'FR', 'FR12345678901', '9957'],
    'Greece uses EL' => ['123456789', 'GR', 'EL123456789', '9933'],
]);

it('refuses a Dutch VAT number in the wrong form (PEPPOL-COMMON-R056-1)', function () {
    expect(fn () => EndpointId::vat('NL12345678B01', 'NL'))->toThrow(InvalidArgumentException::class, 'PEPPOL-COMMON-R056-1');
});

it('refuses a VAT number of a country the EAS code list has no VAT scheme for (PEPPOL-EN16931-CL008)', function () {
    expect(fn () => EndpointId::vat('ES12345678Z', 'ES'))->toThrow(InvalidArgumentException::class, 'PEPPOL-EN16931-CL008');
});

it('refuses a scheme outside the EAS code list and an empty id (PEPPOL-EN16931-CL008)', function () {
    expect(fn () => new EndpointId('12345678', '1234'))->toThrow(InvalidArgumentException::class, 'PEPPOL-EN16931-CL008')
        ->and(fn () => new EndpointId(' ', '0106'))->toThrow(InvalidArgumentException::class, 'PEPPOL-EN16931-R010');
});

// for(): the best address from what is known, never a made up one

it('prefers the KvK number for a Dutch party, then the VAT number, then the GLN', function () {
    expect(EndpointId::for('NL', registration: '12345678', vat: 'NL123456789B01')->schemeId)->toBe('0106')
        ->and(EndpointId::for('NL', registration: null, vat: 'NL123456789B01')->schemeId)->toBe('9944')
        ->and(EndpointId::for('NL', registration: '123', vat: null, gln: '8712345678906')->schemeId)->toBe('0088');
});

it('reads the enterprise number of a Belgian party from its VAT number', function () {
    $endpoint = EndpointId::for('BE', vat: 'BE 0681.845.662');

    expect($endpoint->id)->toBe('0681845662')
        ->and($endpoint->schemeId)->toBe('0208');
});

it('uses the VAT scheme of the country for a party outside the Netherlands and Belgium', function () {
    expect(EndpointId::for('DE', registration: 'HRB 12345', vat: 'DE123456789')->schemeId)->toBe('9930');
});

it('throws with every reason when nothing valid is known, instead of inventing a number (PEPPOL-EN16931-R010)', function () {
    try {
        EndpointId::for('NL', registration: '1234', vat: 'NL1');
        $this->fail('An exception was expected.');
    } catch (InvalidArgumentException $e) {
        expect($e->getMessage())->toContain('PEPPOL-EN16931-R010')
            ->and($e->getMessage())->toContain('PEPPOL-COMMON-R054')
            ->and($e->getMessage())->toContain('PEPPOL-COMMON-R056-1');
    }
});

it('returns null from tryFor() when nothing is known, with no reasons', function () {
    expect(EndpointId::tryFor('NL', null, '', null, $reasons))->toBeNull()
        ->and($reasons)->toBe([]);
});

it('only uses scheme codes that are in the EAS code list', function () {
    expect(array_diff(array_values(EndpointId::VAT_SCHEMES), EndpointId::SCHEMES))->toBe([])
        ->and(EndpointId::SCHEMES)->toContain(EndpointId::SCHEME_KVK, EndpointId::SCHEME_OIN, EndpointId::SCHEME_BE_ENTERPRISE, EndpointId::SCHEME_GLN);
});
