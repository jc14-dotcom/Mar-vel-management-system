@php($documentClass = $size === 'full' ? 'voucher-full' : 'voucher-half')
@php($particularItemCount = max(count($document['items']) + count($document['remarks'] ?? []), 1))
{{-- Cell height excludes the 3pt top and bottom padding. --}}
@php($particularRowHeight = $size === 'half' ? max((128 / $particularItemCount) - 6, 0) : null)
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
                <td class="payee-cell">
                    <table class="detail-field detail-field--payee">
                        <tbody>
                            <tr>
                                <td class="field-label">Paid to</td>
                                <td><span class="detail-line">{{ $document['payee'] }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
                <td class="date-cell">
                    <table class="detail-field detail-field--date">
                        <tbody>
                            <tr>
                                <td class="field-label">Date</td>
                                <td><span class="detail-line">{{ $document['voucher_date_label'] }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
            <tr>
                <td class="scope-cell" colspan="2">
                    <table class="detail-field detail-field--scope">
                        <tbody>
                            <tr>
                                <td class="field-label">Cost Center/Project (Scope of Work)</td>
                                <td><span class="detail-line">{{ $document['project_scope_label'] }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>

    <table class="particulars">
        <colgroup><col style="width: 80%"><col style="width: 20%"></colgroup>
        <thead>
            <tr class="column-head"><th width="80%">PARTICULARS</th><th width="20%">Amount</th></tr>
        </thead>
        <tbody>
            @forelse ($document['items'] as $item)
                <tr>
                    <td width="80%" @if ($particularRowHeight !== null) style="height: {{ $particularRowHeight }}pt" @endif>
                        @if ($item['line_type'] === 'deduction')
                            <strong>Less: </strong>
                        @endif
                        {!! nl2br(e($item['description'])) !!}
                    </td>
                    <td width="20%" @if ($particularRowHeight !== null) style="height: {{ $particularRowHeight }}pt" @endif>
                        {{ $item['amount_label'] }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td width="80%" @if ($particularRowHeight !== null) style="height: {{ $particularRowHeight }}pt" @endif></td>
                    <td width="20%" @if ($particularRowHeight !== null) style="height: {{ $particularRowHeight }}pt" @endif></td>
                </tr>
            @endforelse
            @foreach ($document['remarks'] ?? [] as $remark)
                <tr class="remark-row">
                    <td width="80%" @if ($particularRowHeight !== null) style="height: {{ $particularRowHeight }}pt" @endif>
                        <span class="remark-text--{{ $remark['color'] }}">{!! nl2br(e($remark['text'])) !!}</span>
                    </td>
                    <td width="20%" @if ($particularRowHeight !== null) style="height: {{ $particularRowHeight }}pt" @endif></td>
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
            in <strong>full/partial</strong> payment of amount described above.
        </p>

        <table class="signatures">
            <tbody>
                <tr>
                    <td><div class="signature-name signature-name--prepared">{{ $document['prepared_by'] }}</div><div class="signature-label">PREPARED BY:</div></td>
                    <td><div class="signature-name">{{ $document['recommended_by'] ?? '' }}</div><div class="signature-label">RECOMMENDED BY:</div></td>
                    <td><div class="signature-name">{{ $document['noted_by'] ?? '' }}</div><div class="signature-label">NOTED BY:</div></td>
                </tr>
                <tr>
                    <td><div class="signature-name">{{ $document['checked_by'] ?? '' }}</div><div class="signature-label">CHECKED BY:</div></td>
                    <td><div class="signature-name">{{ $document['approved_by'] ?? '' }}</div><div class="signature-label">APPROVED BY:</div></td>
                    <td><div class="signature-name">{{ $document['received_by'] ?? '' }}</div><div class="signature-label">RECEIVED BY:</div></td>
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
