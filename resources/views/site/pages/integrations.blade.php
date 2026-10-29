@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="hero pb-4">
    <div class="container">
        <p class="eyebrow">Integrations</p>
        <h1>Every integration, with its real status.</h1>
        <p class="lede mt-3">Three labels, used strictly. <span class="chip chip-available">Available</span> works today and is tested. <span class="chip chip-built">Built</span> is written and tested with faked responses but has not run on a live account. <span class="chip chip-planned">Planned</span> does not exist yet.</p>
    </div>
</section>

<section class="section-tight">
    <div class="container">
        @foreach(collect(config('site.integrations'))->groupBy('group') as $group => $items)
            <h2 class="fs-4 mt-4 mb-3">{{ $group }}</h2>
            <div class="table-wrap">
                <table class="table-s">
                    <caption class="visually-hidden">{{ $group }} integrations</caption>
                    <thead><tr><th scope="col">Name</th><th scope="col">Status</th><th scope="col">Notes</th></tr></thead>
                    <tbody>
                    @foreach($items as $item)
                        <tr>
                            <th scope="row" style="background:#fff;text-transform:none;letter-spacing:0;font-size:1rem;color:inherit">{{ $item['name'] }}</th>
                            <td><span class="chip chip-{{ $item['status'] }}">{{ ['available' => 'Available', 'built' => 'Built', 'planned' => 'Planned'][$item['status']] }}</span></td>
                            <td>{{ $item['note'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
        <p class="mt-4">Your credentials for a CRM or WhatsApp belong to your workspace only. We store them encrypted and never reuse them for anyone else.</p>
    </div>
</section>
@include('site.partials.cta')
@endsection
