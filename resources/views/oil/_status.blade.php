{{-- Reading status as a pill. Needs $status. --}}
<span class="pill {{ ['draft' => 'off', 'review' => 'info', 'approved' => ''][$status] ?? 'off' }}">{{ \App\Models\OilSample::STATUSES[$status] ?? $status }}</span>
