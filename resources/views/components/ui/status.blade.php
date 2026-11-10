@props(['status'])
{{-- Where a lead stands with the CRM, in plain words. --}}
@php
    $labels = ['received' => 'Received', 'routed' => 'Waiting for CRM', 'synced' => 'In CRM', 'retrying' => 'Retrying', 'dead' => 'Needs attention', 'duplicate' => 'Duplicate', 'spam' => 'Spam', 'held' => 'Held: no consent'];
    $tone = ['synced' => 'bg-ok-soft text-ok', 'retrying' => 'bg-warn-soft text-warn', 'dead' => 'bg-late-soft text-late', 'held' => 'bg-warn-soft text-warn'][$status] ?? 'bg-surface-3 text-ink-2';
@endphp
<span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $tone }}">{{ $labels[$status] ?? ucfirst($status) }}</span>
