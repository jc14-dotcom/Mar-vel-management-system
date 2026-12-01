<?php

namespace Tests\Feature;

use Barryvdh\DomPDF\Facade\Pdf;
use DOMDocument;
use Dompdf\Frame;
use DOMXPath;
use Tests\TestCase;

class VoucherDocumentViewTest extends TestCase
{
    public function test_voucher_details_render_labels_beside_underlined_values(): void
    {
        $xpath = $this->renderVoucherDocument();
        $fields = $xpath->query('//table[contains(@class, "details")]//table[contains(@class, "detail-field")]/tbody/tr');

        $this->assertSame(3, $fields->length);

        foreach ([
            ['Paid to', 'Office supplies'],
            ['Date', 'November 30, 2026'],
            ['Cost Center/Project (Scope of Work)', 'West Wing - Supplies'],
        ] as $index => [$label, $value]) {
            $field = $fields->item($index);
            $cells = $field->getElementsByTagName('td');
            $labelCell = $cells->item(0);
            $valueCell = $cells->item(1);

            $this->assertSame(2, $cells->length);
            $this->assertSame($label, trim($labelCell->textContent));
            $this->assertSame($value, trim($valueCell->textContent));
            $this->assertSame('detail-line', $valueCell->firstElementChild->getAttribute('class'));
        }
    }

    public function test_particular_columns_render_explicit_eighty_twenty_widths(): void
    {
        $xpath = $this->renderVoucherDocument();
        $cells = $xpath->query('//table[contains(@class, "particulars")]/thead/tr/th | //table[contains(@class, "particulars")]/tbody/tr/td');

        $this->assertSame(['80%', '20%', '80%', '20%'], array_map(
            fn ($cell): string => $cell->getAttribute('width'),
            iterator_to_array($cells),
        ));
    }

    public function test_headings_and_ordered_remarks_render_before_the_total_without_exposing_markup(): void
    {
        $document = $this->voucherDocument();
        $document['items'] = [
            ['description' => 'Electrical work', 'line_type' => 'heading', 'amount_label' => ''],
            ['description' => 'Desk lamp', 'line_type' => 'expense', 'amount_label' => '25.00'],
        ];
        $document['remarks'] = [
            ['text' => "Check before dispatch\nKeep packaging", 'color' => 'black'],
            ['text' => '<strong>Urgent</strong>', 'color' => 'red'],
        ];

        $xpath = $this->renderVoucherDocument($document);
        $rows = $xpath->query('//table[contains(@class, "particulars")]/tbody/tr');
        $this->assertSame(4, $rows->length);

        $headingCells = $rows->item(0)->getElementsByTagName('td');
        $this->assertSame('Electrical work', trim($headingCells->item(0)->textContent));
        $this->assertSame('', trim($headingCells->item(1)->textContent));

        $blackRemark = $rows->item(2)->getElementsByTagName('td')->item(0);
        $this->assertStringContainsString('remark-text--black', $blackRemark->firstElementChild->getAttribute('class'));
        $this->assertSame(1, $blackRemark->getElementsByTagName('br')->length);
        $this->assertSame(
            'Check before dispatch Keep packaging',
            preg_replace('/\s+/', ' ', trim($blackRemark->textContent)),
        );

        $redRemark = $rows->item(3)->getElementsByTagName('td')->item(0);
        $this->assertStringContainsString('remark-text--red', $redRemark->firstElementChild->getAttribute('class'));
        $this->assertSame(0, $redRemark->getElementsByTagName('strong')->length);
        $this->assertSame('<strong>Urgent</strong>', trim($redRemark->textContent));

        $styles = $this->renderPrintStyles();
        $this->assertMatchesRegularExpression('/\.remark-text--black\s*\{\s*color:\s*#171717;/s', $styles);
        $this->assertMatchesRegularExpression('/\.remark-text--red\s*\{\s*color:\s*#b3261e;/s', $styles);
    }

    public function test_half_sheet_particulars_height_is_shared_by_item_and_remark_rows(): void
    {
        $document = $this->voucherDocument();
        $document['remarks'] = [
            ['text' => 'Check packaging', 'color' => 'black'],
        ];

        $xpath = $this->renderVoucherDocument($document);
        $cells = $xpath->query('//table[contains(@class, "particulars")]/tbody/tr/td');

        $this->assertSame(
            ['height: 58pt', 'height: 58pt', 'height: 58pt', 'height: 58pt'],
            array_map(fn ($cell): string => $cell->getAttribute('style'), iterator_to_array($cells)),
        );
    }

    public function test_prepared_by_name_uses_its_compact_signature_class(): void
    {
        $xpath = $this->renderVoucherDocument();
        $preparedByName = $xpath->query('//table[contains(@class, "signatures")]//div[contains(@class, "signature-name--prepared")]');

        $this->assertSame(1, $preparedByName->length);
        $this->assertSame('Prepared By', trim($preparedByName->item(0)->textContent));
    }

    public function test_printed_field_values_and_signature_names_use_dejavu_sans(): void
    {
        $styles = $this->renderPrintStyles();

        $this->assertMatchesRegularExpression('/\.detail-line\s*\{[^}]*font-family:\s*"DejaVu Sans",\s*sans-serif;/s', $styles);
        $this->assertMatchesRegularExpression('/\.signature-name\s*\{[^}]*font-family:\s*"DejaVu Sans",\s*sans-serif;/s', $styles);
    }

    public function test_printed_detail_and_signature_values_resolve_to_dejavu_sans_bold(): void
    {
        $styles = $this->renderPdfTextStyles();

        $this->assertSame([
            'Office supplies' => 'DejaVuSans-Bold',
            'November 30, 2026' => 'DejaVuSans-Bold',
            'West Wing - Supplies' => 'DejaVuSans-Bold',
            'PREPARED BY' => 'DejaVuSans-Bold',
        ], array_column($styles, 'font', 'text'));
    }

    public function test_detail_field_values_render_at_ten_points(): void
    {
        $styles = $this->renderPrintStyles();

        $this->assertMatchesRegularExpression(
            '/\.details\s+\.detail-field--payee\s+\.detail-line,\s*\.details\s+\.detail-field--date\s+\.detail-line,\s*\.details\s+\.detail-field--scope\s+\.detail-line\s*\{\s*font-size:\s*10pt;/s',
            $styles,
        );
    }

    public function test_date_value_renders_at_ten_points_on_half_sheet(): void
    {
        $styles = array_values(array_filter(
            $this->renderPdfTextStyles(),
            fn (array $style): bool => $style['class'] === 'detail-line',
        ));

        $this->assertSame([10.0, 10.0, 10.0], array_column($styles, 'size'));
    }

    public function test_particular_descriptions_and_amounts_render_at_ten_points_on_half_and_full_sheets(): void
    {
        foreach (['half', 'full'] as $size) {
            $styles = $this->renderPdfParticularCellStyles($size);

            $this->assertSame([
                ['text' => 'Paper', 'size' => 10.0],
                ['text' => '25.00', 'size' => 10.0],
            ], $styles);
        }
    }

    public function test_half_sheet_print_view_renders_one_pdf_page(): void
    {
        $pdf = Pdf::loadView('vouchers.print', [
            'sheets' => [[
                'type' => 'half',
                'documents' => [$this->voucherDocument()],
            ]],
            'settings' => $this->printSettings(),
        ])->setPaper('letter', 'portrait');

        $pdf->output();

        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    private function renderVoucherDocument(?array $document = null): DOMXPath
    {
        $html = view('vouchers.partials.document', [
            'size' => 'half',
            'document' => $document ?? $this->voucherDocument(),
            'settings' => $this->printSettings(),
        ])->render();

        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function renderPrintStyles(): string
    {
        $html = view('vouchers.print', [
            'sheets' => [[
                'type' => 'half',
                'documents' => [$this->voucherDocument()],
            ]],
            'settings' => $this->printSettings(),
        ])->render();

        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return (new DOMXPath($document))->query('//style')->item(0)->textContent;
    }

    /**
     * @return list<array{class: string, text: string, font: string, size: float}>
     */
    private function renderPdfTextStyles(): array
    {
        $pdf = Pdf::loadView('vouchers.print', [
            'sheets' => [[
                'type' => 'half',
                'documents' => [$this->voucherDocument()],
            ]],
            'settings' => $this->printSettings(),
        ])->setPaper('letter', 'portrait');
        $styles = [];

        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function (Frame $frame) use (&$styles): void {
                $node = $frame->get_node();
                if (! $node instanceof \DOMElement) {
                    return;
                }

                $class = $node->getAttribute('class');
                if (! str_contains($class, 'detail-line') && ! str_contains($class, 'signature-name')) {
                    return;
                }

                $text = trim($node->textContent);
                if ($text === '') {
                    return;
                }

                $style = $frame->get_style();
                $styles[] = [
                    'class' => $class,
                    'text' => $text,
                    'font' => basename($style->font_family),
                    'size' => $style->font_size,
                ];
            },
        ]]);
        $pdf->output();

        return $styles;
    }

    /**
     * @return list<array{text: string, size: float}>
     */
    private function renderPdfParticularCellStyles(string $size): array
    {
        $pdf = Pdf::loadView('vouchers.print', [
            'sheets' => [[
                'type' => $size,
                'documents' => [$this->voucherDocument()],
            ]],
            'settings' => $this->printSettings(),
        ])->setPaper('letter', 'portrait');
        $styles = [];

        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function (Frame $frame) use (&$styles): void {
                $node = $frame->get_node();
                if (! $node instanceof \DOMElement || $node->tagName !== 'td') {
                    return;
                }

                $ancestor = $node->parentNode;
                while ($ancestor instanceof \DOMElement) {
                    if ($ancestor->tagName === 'table' && str_contains($ancestor->getAttribute('class'), 'particulars')) {
                        break;
                    }

                    $ancestor = $ancestor->parentNode;
                }

                if (! $ancestor instanceof \DOMElement) {
                    return;
                }

                $text = trim($node->textContent);
                if ($text === '') {
                    return;
                }

                $styles[] = [
                    'text' => $text,
                    'size' => $frame->get_style()->font_size,
                ];
            },
        ]]);
        $pdf->output();

        return $styles;
    }

    /**
     * @return array<string, mixed>
     */
    private function voucherDocument(): array
    {
        return [
            'voucher_number' => 'DV-2026-0001',
            'payee' => 'Office supplies',
            'voucher_date_label' => 'November 30, 2026',
            'project_scope_label' => 'West Wing - Supplies',
            'items' => [[
                'description' => 'Paper',
                'line_type' => 'expense',
                'amount_label' => '25.00',
            ]],
            'total_label' => '25.00',
            'prepared_by' => 'Prepared By',
            'recommended_by' => null,
            'noted_by' => null,
            'checked_by' => null,
            'approved_by' => null,
            'received_by' => null,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function printSettings(): array
    {
        return [
            'company_name' => 'Mar-vel',
            'form_number' => 'MCS-OP-ACC-01F3',
            'effective_date' => null,
            'template_revision' => '1',
            'procedural_notices' => '',
        ];
    }
}
