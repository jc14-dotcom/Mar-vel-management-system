<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: letter portrait; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; color: #171717; font-family: "DejaVu Sans", sans-serif; font-size: 8pt; }
        .print-sheet { position: relative; width: 8.5in; page-break-after: always; }
        .print-sheet--half { height: 11in; overflow: hidden; }
        .print-sheet--full { min-height: 11in; }
        .print-sheet:last-child { page-break-after: auto; }
        .voucher-slot { position: absolute; left: 0; width: 8.5in; height: 5.5in; overflow: hidden; }
        .voucher-half { position: relative; box-sizing: content-box; width: auto; height: 378pt; padding: 10pt 22pt 7pt; overflow: hidden; border-bottom: 1px dashed #777; }
        .voucher-full { min-height: 11in; padding: 22pt 30pt 18pt; }
        .voucher-heading { position: relative; margin-bottom: 4pt; text-align: center; }
        .voucher-heading h1 { margin: 0; font-family: "DejaVu Serif", serif; font-size: 17pt; font-weight: 700; line-height: 1.05; text-decoration: underline; }
        .voucher-number { position: absolute; top: 2pt; right: 0; font-size: 7pt; font-weight: 700; }
        .voucher-full .voucher-heading h1 { font-size: 21pt; }
        .details, .particulars, .signatures, .form-meta { width: 100%; border-collapse: collapse; }
        .details { margin-bottom: 4pt; font-size: 8.5pt; }
        .details td { padding: 2pt 4pt 3pt 0; vertical-align: bottom; }
        .detail-line { display: block; min-height: 12pt; border-bottom: 1px solid #303030; font-weight: 600; }
        .date-cell { width: 31%; padding-left: 10pt !important; }
        .scope-cell { padding-top: 2pt !important; }
        .particulars { border: 1px solid #202020; table-layout: fixed; }
        .particulars thead { display: table-header-group; }
        .voucher-half .particulars tr { page-break-inside: avoid; }
        .particulars th { border-bottom: 1px solid #202020; padding: 3pt 5pt; font-weight: 700; }
        .particulars thead .repeat-number th { border: 0; padding: 2pt 4pt; text-align: right; font-size: 7pt; font-weight: 400; }
        .particulars thead .column-head th:first-child { width: 77%; text-align: center; letter-spacing: .23em; }
        .particulars thead .column-head th:last-child { width: 23%; border-left: 1px solid #202020; text-align: center; }
        .particulars tbody { vertical-align: top; }
        .particulars tbody td { padding: 3pt 6pt; vertical-align: top; line-height: 1.15; overflow-wrap: break-word; }
        .particulars tbody td:last-child { border-left: 1px solid #202020; text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .voucher-half .particulars tbody { height: 128pt; }
        .voucher-final { page-break-inside: avoid; }
        .total { display: table; width: 100%; border-top: 2px solid #202020; border-bottom: 2px solid #202020; margin-top: -1px; padding: 3pt 5pt; font-size: 11pt; }
        .total-label, .total-amount { display: table-cell; }
        .total-label { text-align: right; font-weight: 700; }
        .total-amount { width: 23%; border-left: 1px solid #202020; text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }
        .receipt { margin: 5pt 0 2pt; line-height: 1.25; }
        .receipt strong { text-decoration: underline; }
        .signatures { margin-top: 4pt; table-layout: fixed; page-break-inside: avoid; }
        .signatures td { width: 33.333%; padding: 6pt 8pt 2pt; text-align: center; vertical-align: bottom; }
        .signature-name { min-height: 16pt; border-bottom: 1px solid #202020; font-weight: 600; }
        .signature-label { margin-top: 2pt; font-size: 7.5pt; font-weight: 700; }
        .form-meta { margin-top: 5pt; border-top: 1px solid #202020; border-bottom: 1px solid #202020; font-size: 7pt; }
        .form-meta td { padding: 3pt 5pt; }
        .form-meta td:nth-child(2) { text-align: center; }
        .form-meta td:last-child { text-align: right; }
        .notice { margin: 2pt 0 0; font-size: 6pt; font-style: italic; line-height: 1.15; text-align: center; }
        .cut-guide { position: absolute; top: 5.5in; left: .25in; right: .25in; border-top: 1px dashed #777; text-align: center; color: #555; font-size: 6pt; }
        .full-sheet-label { margin: 0 0 4pt; text-align: right; font-size: 7pt; }
        .voucher-full .details { margin-bottom: 10pt; font-size: 10pt; }
        .voucher-full .detail-line { min-height: 18pt; }
        .voucher-full .particulars tbody td { padding: 5pt 8pt; font-size: 9pt; }
        .voucher-full .total { margin-top: 2pt; font-size: 12pt; }
        .voucher-full .receipt { margin-top: 12pt; font-size: 9pt; }
        .voucher-full .signatures { margin-top: 20pt; }
        .voucher-full .signatures td { padding: 12pt 10pt 4pt; }
        .voucher-full .signature-name { min-height: 25pt; }
        .voucher-full .signature-label { font-size: 9pt; }
        .voucher-full .form-meta { margin-top: 14pt; font-size: 8pt; }
        .voucher-full .notice { margin-top: 4pt; font-size: 7pt; }
    </style>
</head>
<body>
    @foreach ($sheets as $sheet)
            <section class="print-sheet {{ $sheet['type'] === 'half' ? 'print-sheet--half' : 'print-sheet--full' }}">
            @if ($sheet['type'] === 'full')
                @include('vouchers.partials.document', ['document' => $sheet['documents'][0], 'settings' => $settings, 'size' => 'full'])
            @else
                    @foreach ($sheet['documents'] as $index => $document)
                        <div class="voucher-slot" style="top: {{ $index === 0 ? '0' : '5.5in' }}">
                            @include('vouchers.partials.document', ['document' => $document, 'settings' => $settings, 'size' => 'half'])
                        </div>
                @endforeach
                <div class="cut-guide">CUT GUIDE</div>
            @endif
        </section>
    @endforeach
</body>
</html>
