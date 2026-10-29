{{-- Notes, calls and tasks for a contact or deal. $subject is the record; $action is the form target. --}}
@php($canAct = auth()->user()->canAct())
<section class="panel mb-3">
    <div class="panel-head"><h2>Activity</h2></div>
    @if($canAct)
        <form method="post" action="{{ $action }}" class="panel-body border-bottom" novalidate>
            @csrf
            <div class="row g-2 align-items-end">
                <div class="col-sm-3"><label class="form-label" for="kind">Type</label><select class="form-select form-select-sm" id="kind" name="kind">@foreach(\App\Models\Activity::KINDS as $key => $label)<option value="{{ $key }}" @selected(old('kind', 'note') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-sm-4"><label class="form-label" for="due_at">Due (tasks)</label><input class="form-control form-control-sm @error('due_at') is-invalid @enderror" id="due_at" type="datetime-local" name="due_at" value="{{ old('due_at') }}">@error('due_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-12"><label class="form-label" for="body">Details</label><textarea class="form-control @error('body') is-invalid @enderror" id="body" name="body" rows="2" maxlength="2000" required>{{ old('body') }}</textarea>@error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Add</button></div>
            </div>
        </form>
    @endif
    <ul class="list-unstyled mb-0">
        @forelse($subject->activities as $a)
            <li class="p-3 border-bottom d-flex gap-3 align-items-start">
                <span class="tag">{{ \App\Models\Activity::KINDS[$a->kind] ?? $a->kind }}</span>
                <div class="flex-grow-1">
                    <div class="{{ $a->completed_at ? 'text-decoration-line-through text-muted-2' : '' }}">{{ $a->body }}</div>
                    <div class="fs-xs text-muted-2">{{ $a->user?->name ?? 'System' }} · {{ $a->created_at->diffForHumans() }}@if($a->isTask() && $a->due_at) · due {{ $a->due_at->format('j M, H:i') }}@if($a->isOverdue()) <span class="text-danger fw-medium">overdue</span>@endif @endif</div>
                </div>
                @if($a->isTask() && $canAct)
                    <form method="post" action="{{ route('activities.toggle', $a) }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">{{ $a->completed_at ? 'Reopen' : 'Done' }}</button></form>
                @endif
            </li>
        @empty
            <li class="empty"><i class="bi bi-chat-square-text"></i>Nothing recorded yet.</li>
        @endforelse
    </ul>
</section>
