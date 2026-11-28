{{-- Severity as a coloured pill. Needs $severity (may be null). --}}
@php($class = ['normal' => '', 'monitor' => 'info', 'caution' => 'warn', 'critical' => 'danger'][$severity ?? ''] ?? 'off')
<span class="pill {{ $class }}">{{ \App\Models\OilSample::SEVERITIES[$severity ?? ''] ?? 'Not rated' }}</span>
