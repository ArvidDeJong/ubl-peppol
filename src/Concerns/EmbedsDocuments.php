<?php

declare(strict_types=1);

namespace Darvis\UblPeppol\Concerns;

use DOMElement;
use InvalidArgumentException;

/**
 * Attaches a file, such as the PDF of the invoice, to the document as an additional supporting
 * document (BG-24) with the file embedded as base64 (BT-125). Shared by both builders, which
 * provide addChildElement() and the root element.
 */
trait EmbedsDocuments
{
    /**
     * The mime codes PEPPOL accepts for an embedded document (PEPPOL-EN16931-CL001), copied from
     * the $MIMECODE variable of the official Schematron, release May 2026.
     *
     * @var list<string>
     */
    public const EMBEDDED_MIME_CODES = [
        'application/pdf',
        'image/png',
        'image/jpeg',
        'text/csv',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.spreadsheet',
    ];

    /**
     * Embed a file in the document as an additional supporting document (BG-24).
     *
     * @param  string  $id  Supporting document reference (BT-122), for example the invoice number
     * @param  string  $content  The file itself, not base64: the builder encodes it
     * @param  string  $mimeCode  One of EMBEDDED_MIME_CODES (PEPPOL-EN16931-CL001)
     * @param  string  $filename  The file name the receiver sees (BT-125, attribute filename)
     * @param  string|null  $description  Supporting document description (BT-123), at most once (UBL-SR-33)
     *
     * @throws InvalidArgumentException On an empty reference, file or file name, or a mime code PEPPOL refuses
     */
    public function addEmbeddedDocument(string $id, string $content, string $mimeCode, string $filename, ?string $description = null): self
    {
        if (trim($id) === '') {
            throw new InvalidArgumentException('An embedded document needs a supporting document reference (BR-52).');
        }

        if ($content === '') {
            throw new InvalidArgumentException('An embedded document cannot be empty.');
        }

        if (trim($filename) === '') {
            throw new InvalidArgumentException('An embedded document needs a file name (BT-125).');
        }

        if (! in_array($mimeCode, self::EMBEDDED_MIME_CODES, true)) {
            throw new InvalidArgumentException("Mime code '{$mimeCode}' is not allowed for an embedded document (PEPPOL-EN16931-CL001). Allowed: ".implode(', ', self::EMBEDDED_MIME_CODES).'.');
        }

        $root = $this->embeddedDocumentParent();
        $reference = $this->createElement('cac', 'AdditionalDocumentReference');
        $this->addChildElement($reference, 'cbc', 'ID', $id);

        if ($description !== null && trim($description) !== '') {
            $this->addChildElement($reference, 'cbc', 'DocumentDescription', $description);
        }

        $attachment = $this->addChildElement($reference, 'cac', 'Attachment');
        $this->addChildElement($attachment, 'cbc', 'EmbeddedDocumentBinaryObject', base64_encode($content), [
            'mimeCode' => $mimeCode,
            'filename' => $filename,
        ]);

        // In schema order, also when the parties or the lines are already there: the Belgian
        // builder writes elements in the order they are added.
        $root->insertBefore($reference, $this->firstElementAfterSupportingDocuments($root));

        return $this;
    }

    /**
     * The first child of the root that the UBL schema puts behind the additional supporting
     * documents, or null to append. In a credit note the originator reference comes behind them,
     * in an invoice in front.
     */
    private function firstElementAfterSupportingDocuments(DOMElement $root): ?DOMElement
    {
        $followers = [
            'cac:StatementDocumentReference', 'cac:ProjectReference', 'cac:Signature',
            'cac:AccountingSupplierParty', 'cac:AccountingCustomerParty', 'cac:PayeeParty',
            'cac:BuyerCustomerParty', 'cac:SellerSupplierParty', 'cac:TaxRepresentativeParty',
            'cac:Delivery', 'cac:DeliveryTerms', 'cac:PaymentMeans', 'cac:PaymentTerms',
            'cac:PrepaidPayment', 'cac:AllowanceCharge', 'cac:TaxExchangeRate',
            'cac:PricingExchangeRate', 'cac:PaymentExchangeRate', 'cac:PaymentAlternativeExchangeRate',
            'cac:TaxTotal', 'cac:WithholdingTaxTotal', 'cac:LegalMonetaryTotal', 'cac:InvoiceLine',
            'cac:CreditNoteLine',
        ];

        if ($root->localName === 'CreditNote' || $root->nodeName === 'CreditNote') {
            $followers[] = 'cac:OriginatorDocumentReference';
        }

        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement && in_array($child->nodeName, $followers, true)) {
                return $child;
            }
        }

        return null;
    }

    /**
     * The element the supporting document is appended to: the root of the document.
     */
    private function embeddedDocumentParent(): DOMElement
    {
        if (! isset($this->rootElement)) {
            throw new \RuntimeException('Create the document first with createDocument() or createCreditNoteDocument().');
        }

        return $this->rootElement;
    }
}
