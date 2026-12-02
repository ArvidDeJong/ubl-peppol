<?php

declare(strict_types=1);

use Darvis\UblPeppol\UblBeBis3Service;
use Darvis\UblPeppol\UblNlBis3Service;

/**
 * Additional supporting documents (BG-24) with an embedded file (BT-125), such as the PDF of the
 * invoice, on both builders.
 */
function embeddedXpath(string $xml): DOMXPath
{
    $dom = new DOMDocument;
    $dom->loadXML($xml);

    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
    $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

    return $xpath;
}

/**
 * Pest calls a closure in a dataset, so each test gets a fresh builder.
 */
function embeddedBuilders(): array
{
    return [
        'Dutch' => fn () => (new UblNlBis3Service)->createDocument()->addInvoiceHeader('INV-1', '2026-01-15', '2026-02-14'),
        'Belgian' => fn () => (new UblBeBis3Service)->createDocument()->addInvoiceHeader('INV-1', '2026-01-15', '2026-02-14'),
    ];
}

it('embeds the file as base64 with its mime code and file name (BG-24, BT-122, BT-125)', function (UblNlBis3Service|UblBeBis3Service $ubl) {
    $xml = $ubl->addEmbeddedDocument('INV-1', '%PDF-1.4 test', 'application/pdf', 'Invoice INV-1.pdf', 'Invoice')->generateXml();
    $xpath = embeddedXpath($xml);
    $object = '//cac:AdditionalDocumentReference/cac:Attachment/cbc:EmbeddedDocumentBinaryObject';

    expect($xpath->evaluate('string(//cac:AdditionalDocumentReference/cbc:ID)'))->toBe('INV-1')
        ->and($xpath->evaluate('string(//cac:AdditionalDocumentReference/cbc:DocumentDescription)'))->toBe('Invoice')
        ->and(base64_decode($xpath->evaluate('string('.$object.')')))->toBe('%PDF-1.4 test')
        ->and($xpath->evaluate('string('.$object.'/@mimeCode)'))->toBe('application/pdf')
        ->and($xpath->evaluate('string('.$object.'/@filename)'))->toBe('Invoice INV-1.pdf');
})->with(embeddedBuilders());

it('refuses a mime code PEPPOL does not accept (PEPPOL-EN16931-CL001)', function (UblNlBis3Service|UblBeBis3Service $ubl) {
    expect(fn () => $ubl->addEmbeddedDocument('INV-1', 'x', 'application/xml', 'invoice.xml'))
        ->toThrow(InvalidArgumentException::class, 'PEPPOL-EN16931-CL001');
})->with(embeddedBuilders());

it('refuses an embedded document without a reference, a file or a file name (BR-52, BT-125)', function (UblNlBis3Service|UblBeBis3Service $ubl) {
    expect(fn () => $ubl->addEmbeddedDocument(' ', 'x', 'application/pdf', 'a.pdf'))->toThrow(InvalidArgumentException::class, 'BR-52')
        ->and(fn () => $ubl->addEmbeddedDocument('INV-1', '', 'application/pdf', 'a.pdf'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $ubl->addEmbeddedDocument('INV-1', 'x', 'application/pdf', ' '))->toThrow(InvalidArgumentException::class, 'BT-125');
})->with(embeddedBuilders());

it('writes no description nobody asked for (BT-123)', function (UblNlBis3Service|UblBeBis3Service $ubl) {
    expect($ubl->addEmbeddedDocument('INV-1', 'x', 'application/pdf', 'a.pdf')->generateXml())->not->toContain('DocumentDescription');
})->with(embeddedBuilders());

it('puts the embedded document in schema order, also when it is added after the parties', function (UblNlBis3Service|UblBeBis3Service $ubl) {
    $xml = $ubl
        ->addAdditionalDocumentReference('DOC-1')
        ->addAccountingSupplierParty('0123456749', '0208', '0123456749', 'Supplier BV', 'Grote Markt 1', '1000', 'Brussel', 'BE', 'BE0123456749')
        ->addEmbeddedDocument('INV-1', 'x', 'application/pdf', 'a.pdf')
        ->generateXml();
    $xpath = embeddedXpath($xml);

    expect($xpath->evaluate('string(//cac:AdditionalDocumentReference[2]/cbc:ID)'))->toBe('INV-1')
        ->and($xpath->evaluate('name(//cac:AdditionalDocumentReference[2]/following-sibling::*[1])'))->toBe('cac:AccountingSupplierParty');
})->with(embeddedBuilders());

it('writes the description the Dutch builder was given, as the Belgian builder already did (BT-123)', function () {
    $xml = (new UblNlBis3Service)->createDocument()->addInvoiceHeader('INV-1', '2026-01-15', '2026-02-14')
        ->addAdditionalDocumentReference('DOC-1', 'Timesheet')
        ->generateXml();

    expect(embeddedXpath($xml)->evaluate('string(//cac:AdditionalDocumentReference/cbc:DocumentDescription)'))->toBe('Timesheet');
});
