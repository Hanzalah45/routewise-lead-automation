@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">Integrations</p>
        <h1>Every connection, <em>with its real status.</em></h1>
        <p class="lede">Three labels, used strictly.</p>
        <ul class="ruled mt-4" style="max-width:46rem">
            <li><span class="mark mark-available" style="justify-self:start">Available</span><p>Works today. Covered by automated tests and checked on the running product.</p></li>
            <li><span class="mark mark-built" style="justify-self:start">Built</span><p>Written to the provider's documentation and tested with faked responses. Not yet run on a live account.</p></li>
            <li><span class="mark mark-planned" style="justify-self:start">Planned</span><p>Does not exist yet.</p></li>
        </ul>
    </div>
</section>

<section class="section">
    <div class="wrap">
        @foreach(collect(config('site.integrations'))->groupBy('group') as $group => $items)
            <div class="mb-5">
                <h2 class="mb-3">{{ $group }}</h2>
                <div class="table-wrap">
                    <table class="tbl tbl-stack">
                        <caption class="visually-hidden">{{ $group }} integrations</caption>
                        <thead><tr><th scope="col">Name</th><th scope="col">Status</th><th scope="col">Notes</th></tr></thead>
                        <tbody>
                        @foreach($items as $item)
                            <tr>
                                <th scope="row">{{ $item['name'] }}</th>
                                <td><span class="mark mark-{{ $item['status'] }}">{{ ['available' => 'Available', 'built' => 'Built', 'planned' => 'Planned'][$item['status']] }}</span></td>
                                <td>{{ $item['note'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
        <div class="split mt-5">
            <p class="statement">Your credentials are <em>yours alone.</em></p>
            <p>A WhatsApp token belongs to one workspace. It is stored encrypted and never reused for anyone else. Documentation for the webhook format is on the <a href="{{ route('site.platform') }}#intake">Platform page</a> and in the app's Sources screen.</p>
        </div>
    </div>
</section>
@include('site.partials.closing')
@endsection
