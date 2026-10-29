{{-- Inside the account dropdown: the workspace you are in, the others you can switch to, and a way to make a new one. --}}
@php
    $current = app(\App\Support\CurrentWorkspace::class)->get();
    $others = $user->memberships()->where('status', 'active')->with('workspace')->get()->pluck('workspace')->filter(fn ($w) => $w && $w->status === 'active' && $w->id !== $current?->id);
@endphp
@if($current)
    <li class="px-3 pt-2 fs-xs text-muted-2">Workspace</li>
    <li class="px-3 pb-2 fw-medium fs-sm">{{ $current->name }}</li>
    @foreach($others as $other)
        <li><form method="post" action="{{ route('workspaces.switch', $other->uuid) }}">@csrf<button class="dropdown-item"><i class="bi bi-arrow-left-right me-2"></i>Switch to {{ $other->name }}</button></form></li>
    @endforeach
    @unless(config('routewise.public_demo'))
        <li><a class="dropdown-item" href="{{ route('onboarding.create') }}"><i class="bi bi-plus-lg me-2"></i>New workspace</a></li>
    @endunless
    <li><hr class="dropdown-divider my-1"></li>
@endif
