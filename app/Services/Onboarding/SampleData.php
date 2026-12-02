<?php

namespace App\Services\Onboarding;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Services\Leads\LeadPipeline;
use App\Support\CurrentWorkspace;

/** Clearly labelled demo content for a new workspace. Everything it creates is marked "sample-" so it can be removed without touching real data. */
class SampleData
{
    private const OWNERS = [['Sample Owner One', 'one', 'US,CA'], ['Sample Owner Two', 'two', 'GB,DE,FR'], ['Sample Owner Three', 'three', null]];

    private const LEADS = [
        ['sample-1', ['name' => 'Alex Morgan', 'email' => 'alex@northwind.sample.example', 'phone' => '+1 415 555 0101', 'company' => 'Sample: Northwind Ltd', 'job_title' => 'Head of Sales', 'country' => 'US', 'message' => 'We need pricing and a demo this week for 20 seats.', 'consent' => true]],
        ['sample-2', ['name' => 'Emma Hughes', 'email' => 'emma@brightline.sample.example', 'phone' => '+44 20 7946 0100', 'company' => 'Sample: Brightline', 'job_title' => 'Director', 'country' => 'GB', 'message' => 'Looking for a quote. Budget approved for next quarter.', 'consent' => true]],
        ['sample-3', ['name' => 'Sam Webster', 'email' => 'sam@gmail.sample.example', 'country' => 'DE', 'message' => 'info', 'consent' => true]],
        ['sample-4', ['name' => 'Dana Cole', 'email' => 'dana@harbor.sample.example', 'phone' => '+1 206 555 0188', 'company' => 'Sample: Harbor Co', 'job_title' => 'Owner', 'country' => 'US', 'message' => 'How does it work and what does it cost for a small team?', 'consent' => true]],
        ['sample-5', ['name' => 'Spam Bot', 'email' => 'bot@mailinator.com', 'company' => 'x', 'message' => 'We offer SEO services and cheap backlinks. Click here', 'consent' => true]],
        ['sample-6', ['name' => 'Lee Park', 'email' => 'lee@optout.sample.example', 'company' => 'Sample: Opt-out Inc', 'country' => 'US', 'message' => 'Quote please', 'consent' => false]],
    ];

    public function __construct(private readonly LeadPipeline $pipeline, private readonly CurrentWorkspace $current) {}

    /** Three owners, a website source and six leads pushed through the real pipeline. */
    public function load(): void
    {
        $source = LeadSource::firstOrNew(['slug' => 'sample-'.substr(md5((string) $this->current->id()), 0, 6)]);
        if (! $source->exists) {
            $source->name = 'Sample website form';
            $source->active = true;
            $source->setSecret(LeadSource::generateSecret());
            $source->save();
        }

        foreach (self::OWNERS as [$name, $slug, $regions]) {
            Owner::firstOrCreate(['email' => "{$slug}@sample.routewise.example"], ['name' => $name, 'regions' => $regions, 'capacity_per_day' => 20, 'active' => true]);
        }

        foreach (self::LEADS as [$externalId, $payload]) {
            $this->pipeline->ingest($source, $payload, $externalId);
        }
    }

    /** Removes only what load() created. Returns how many leads went. */
    public function remove(): int
    {
        $leads = Lead::where('external_id', 'like', 'sample-%')->get();
        $leads->each->delete();
        Owner::where('email', 'like', '%@sample.routewise.example')->delete();
        LeadSource::where('slug', 'like', 'sample-%')->get()->each(fn (LeadSource $s) => $s->leads()->count() === 0 ? $s->delete() : null);

        return $leads->count();
    }

    public function exists(): bool
    {
        return Lead::where('external_id', 'like', 'sample-%')->exists();
    }
}
