@php($documentClass = $size === 'full' ? 'voucher-full' : 'voucher-half')
<article class="{{ $documentClass }}">
    @if ($size === 'full')
        <p class="full-sheet-label">CONTINUED AS NEEDED</p>
    @endif

    <header class="voucher-heading">
        <span class="voucher-number">Voucher No. {{ $document['voucher_number'] }}</span>
        <h1>VOUCHER FORM</h1>
    </header>

    <table class="details">
        <tbody>
            <tr>
                <td>
                    Paid to
                    <span class="detail-line">{{ $document['payee'] }}</span>
                </td>
                <td class="date-cell">
                    Date
                    <span class="detail-line">{{ $document['voucher_date_label'] }}</span>
                </td>
            </tr>
            <tr>
                <td class="scope-cell" colspan="2">
                    Cost Center/Project (Scope of Work)
                    <span class="detail-line">{{ $document['project_scope_label'] }}</span>
                </td>
            </tr>
        </tbody>
    </table>

    <table class="particulars">
        <thead>
            <tr class="repeat-number"><th colspan="2">Voucher No. {{ $document['voucher_number'] }}</th></tr>
            <tr class="column-head"><th>PARTICULARS</th><th>Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($document['items'] as $item)
                <tr>
                    <td>
                        @if ($item['line_type'] === 'deduction')
                            <strong>Less: </strong>
                        @endif
                        {!! nl2br(e($item['description'])) !!}
                    </td>
                    <td>{{ $item['amount_label'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="voucher-final">
        <div class="total">
            <span class="total-label">TOTAL ₱</span>
            <span class="total-amount">{{ $document['total_label'] }}</span>
        </div>

        <p class="receipt">
            RECEIVED FROM <strong>{{ $settings['company_name'] }}</strong> the amount of PESOS Php __________
            in <strong>{{ $document['payment_type_label'] }}</strong> payment of amount described above.
        </p>

        <table class="signatures">
            <tbody>
                <tr>
                    <td><div class="signature-name">{{ $document['prepared_by'] }}</div><div class="signature-label">PREPARED BY:</div></td>
                    <td><div class="signature-name"></div><div class="signature-label">RECOMMENDED BY:</div></td>
                    <td><div class="signature-name"></div><div class="signature-label">NOTED BY:</div></td>
                </tr>
                <tr>
                    <td><div class="signature-name"></div><div class="signature-label">CHECKED BY:</div></td>
                    <td><div class="signature-name"></div><div class="signature-label">APPROVED BY:</div></td>
                    <td><div class="signature-name"></div><div class="signature-label">RECEIVED BY:</div></td>
                </tr>
            </tbody>
        </table>

        <table class="form-meta">
            <tbody>
                <tr>
                    <td>Form No.: <strong>{{ $settings['form_number'] }}</strong></td>
                    <td>Effective Date: <strong>{{ $settings['effective_date'] ? date('m/d/Y', strtotime($settings['effective_date'])) : '' }}</strong></td>
                    <td>Revision No.: <strong>{{ $settings['template_revision'] }}</strong></td>
                </tr>
            </tbody>
        </table>
        <p class="notice">{{ $settings['procedural_notices'] }}</p>
    </div>
</article>
