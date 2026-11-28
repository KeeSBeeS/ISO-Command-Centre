@extends('layouts.app')
@section('title','History of '.$customer->company_name.' | ISO Admin')
@section('page_title','Client history')
@section('content')
<div class="page-head">
    <div><h2>History of {{ $customer->company_name }}</h2><p>Every add, edit, delete and restore, with who did it. Entries can't be changed.</p></div>
    <div class="actions"><a class="btn" href="{{ route('clients.show', $customer) }}">Back to client</a></div>
</div>
<div class="card flush">
    <div class="table-wrap" style="border:0;border-radius:0">
        <table>
            <thead><tr><th>When</th><th>Who</th><th>What</th><th>Changes</th></tr></thead>
            <tbody>
            @forelse($changes as $change)
                <tr>
                    <td style="white-space:nowrap">{{ optional($change->created_at)->format('d M Y H:i') }}</td>
                    <td>{{ $change->user_name ?? 'System' }}</td>
                    <td><span class="pill {{ ['deleted' => 'danger', 'edited' => 'warn', 'restored' => 'info'][$change->action] ?? '' }}">{{ ucfirst($change->action) }}</span> {{ $change->subject_type }} <strong>{{ $change->subject_label }}</strong></td>
                    <td class="small" style="word-break:break-word">
                        @foreach($change->changes ?? [] as $field => [$old, $new])
                            @php($show = fn ($v) => $v === null || $v === '' || $v === [] ? '—' : (is_scalar($v) ? (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE)))
                            <div><span class="muted">{{ str_replace('_', ' ', $field) }}:</span> {{ \Illuminate\Support\Str::limit($show($old), 200) }} → {{ \Illuminate\Support\Str::limit($show($new), 200) }}</div>
                        @endforeach
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Nothing recorded yet. Changes are recorded from v3.3.0 on.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="pagination">{{ $changes->links() }}</div>
@endsection
