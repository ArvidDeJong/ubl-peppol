## darvis/ubl-peppol

Builds UBL 2.1 invoices and credit notes that pass PEPPOL BIS Billing 3.0 and EN 16931 validation, for the Netherlands and Belgium. It is a plain PHP library: the builders, the validator and the VAT and company number checks never touch Laravel.

- Pick the builder by the RECEIVER's country, not the sender's: `UblNlBis3Service` builds Dutch invoices and credit notes and checks the Dutch NL-R rules, `UblBeBis3Service` builds Belgian ones and checks the totals. They are separate classes because their checks and their signatures differ. Never add a country flag to one of them.
- Build a document in the order of the UBL schema: `createDocument()`, the header, the references, the supplier and the customer, delivery and payment, then the tax total, the monetary total and the lines LAST, then `generateXml()`. The order of elements inside UBL is fixed, and a receiver rejects XML with the right values in the wrong order. The Dutch builder puts the elements under `<Invoice>` in schema order itself when it generates, so there the order of the calls does not matter. The Belgian builder only moves the totals in front of the lines; for everything else it writes what you call, in the order you call it.
- Validate before sending. `$service->validate()` returns an `InvoiceValidationResult` with `isValid()`, `getErrorsAsString()` and `getCorrections()`; `generateXml(validateFirst: true)` does both and throws on failure. `validate()` never changes the document: the corrections are SUGGESTED totals, only from the Belgian builder and only when the amounts do not add up. The Dutch `validate()` checks code formats and NL-R rules, not amounts, and calls an empty document valid. Credit note rules are only enforced by `generateXml()`. Never ship a first integration without also running the output through an official validator once, because this package checks the rules it implements, not the receiver's full Schematron.
- The legal registration (`PartyLegalEntity/CompanyID`, BT-30 and BT-47) is a KvK number under scheme `0106` or an OIN under `0190` for a Dutch party (NL-R-003, NL-R-005), never the VAT number. With the Dutch builder call `addSupplierLegalRegistration($kvkNumber)`, and `addCustomerLegalRegistration($number, $schemeId)` for a customer whose scheme is not `0106`.
- `addAccountingCost($value)` (BT-19) is optional and only for a reference the buyer gave; the builders write none by default. In the Dutch `addLegalMonetaryTotal()` pass `allowance_total_amount` and `prepaid_amount` when there is a discount or a prepayment, or BR-CO-13 and BR-CO-16 fail at the receiver.
- Take the endpoint of a party (BT-34, BT-49) from `Darvis\UblPeppol\Identifiers\EndpointId::for($country, registration:, vat:, gln:)` and pass `$endpoint->id` and `$endpoint->schemeId`. It picks the KvK number (0106) or Belgian enterprise number (0208), then the VAT scheme of the country (9944 for NL), then the GLN (0088), and throws when nothing valid is known. Never pad, cut or generate an identifier to fill the endpoint: a receiver books it as the identity of the party.
- Embed the PDF of the invoice with `addEmbeddedDocument($invoiceNumber, $pdfBinary, 'application/pdf', $filename)` on either builder, not by editing the generated XML. Pass the file, not base64; only the mime codes in `EMBEDDED_MIME_CODES` are accepted (PEPPOL-EN16931-CL001).
- `UblValidator` is a set of STATIC helpers for single values (unit codes, currency, IBAN, VAT format, tax categories). It does not validate a whole document; that is the builder's `validate()`.
- Amounts on a credit note are positive. The document type and the type code 381 say it is a credit, not a minus sign, and a credit note carries a `BillingReference` to the invoice it corrects. Only NL-R-001 requires it, when the supplier in the document is in the Netherlands, whichever builder you use; for any other supplier `generateXml()` writes it and `validate()` warns (`UBL-PEPPOL-CN-05`). Take the invoice number from a link stored on the credit note, never parse it from a line description. Both builders build credit notes with `createCreditNoteDocument()`, `addCreditNoteHeader()`, `addBillingReference()` and `addCreditNoteLine()`. Never call `addInvoiceHeader()` or `addInvoiceLine()` on a credit note. `addCreditNoteLine()` makes the price, the quantity and the line amount positive, but the tax total and the monetary total are written as you pass them, and the Belgian `generateXml()` throws a `CreditNoteValidationException` (an `InvalidArgumentException`) on a negative total (`UBL-PEPPOL-CN-03`, `UBL-PEPPOL-CN-04`). Pass the totals as positive numbers. Read the failing rules with `getRuleIds()`, never by parsing the message. Rules starting with `UBL-PEPPOL-` belong to this package, not to the PEPPOL specification.
- Never explain a PEPPOL rule (`BR-CO-15`, `NL-R-001`) from memory. Use the `explain-rule` tool of the `ubl-peppol` MCP server, or `Darvis\UblPeppol\Rules\RuleCatalog::find($id)` in PHP: both quote the official text of the current OpenPEPPOL release. Rule ids starting with `UBL-PEPPOL-` belong to this package, not to the specification.
- The VAT category (`tax_category_id`) is a tax decision; `Darvis\UblPeppol\Vat\VatCategory` explains each one (`description()`, `rules()`, `VatCategory::guide('nl')`). `K` is an intra-community supply, `AE` reverse charge, `E` exempt, `G` export outside the EU, `O` not subject to VAT; all at 0%. Their VAT breakdown needs an exemption reason: pass `tax_exemption_reason_code` (BT-121, `VatExemptionReason`) and/or `tax_exemption_reason` (BT-120, any language) in the `addTaxTotal()` entry. For `K`, `AE`, `G` and `O` the builder writes the matching `VATEX-EU-...` code when you pass none; for `E` you must pass one. A reason on `S` or `Z` throws. Category `K` also needs `addDelivery()` with the date and the country (BR-IC-11, BR-IC-12).
- A VIES answer of "valid" means the number exists right now, nothing more. `ViesService` (needs the `soap` extension) also returns `'valid' => false` when VIES could not answer; then `error` is not null. Treat that as unknown and never block an invoice on it.
- The Laravel layer is optional and separate: the service provider, `PeppolService`, the `PeppolLog` model and the `peppol:cleanup` command. Never import `Illuminate\...` anywhere else in `src/`; a test in the suite fails if you do, because that would break every plain-PHP user.
- The log table is opt-in. It arrives by publishing `--tag=ubl-peppol-migrations`, not automatically, so do not write code that assumes `peppol_logs` exists. `PeppolService` sends without it and then returns `'log_id' => null`; ask `PeppolLog::tableExists()` before you query the model yourself.
- Create a builder per document with `new UblNlBis3Service()`. The container binds the Dutch builder as a singleton, so a second `app(UblNlBis3Service::class)->createDocument()` throws.
- `PeppolService::sendInvoice()` calls `$invoice->update(['peppol_sent_at' => now()])` after a successful send. A host model without that column turns a send that worked into `'success' => false`; add the column or use `sendUblXml()`.
- Config is read through the config file only in the Laravel layer. In plain PHP the builders take everything through their method parameters.

@verbatim
<code-snippet name="Generate and validate a Dutch invoice" lang="php">
use Darvis\UblPeppol\UblNlBis3Service;

$ubl = new UblNlBis3Service();
$ubl->createDocument();
$ubl->addInvoiceHeader('INV-001', '2026-01-15', '2026-02-14');
// ... supplier, customer, lines, tax total, monetary total

$result = $ubl->validate();

if (! $result->isValid()) {
    throw new RuntimeException($result->getErrorsAsString());
}

$xml = $ubl->generateXml();
</code-snippet>
@endverbatim
