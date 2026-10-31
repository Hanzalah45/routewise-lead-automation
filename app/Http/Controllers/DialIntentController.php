<?php

namespace App\Http\Controllers;

use App\Models\CallIntent;
use App\Models\Lead;
use App\Services\Calls\ZoomConnection;
use App\Support\CallSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Written when a person presses "Call here" on a lead, just before the number goes to the Zoom Phone dialer. It only records who pressed it,
 * so the call the phone system reports a moment later can be credited to them. It places no call and changes nothing on the lead.
 */
class DialIntentController extends Controller
{
    public function store(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(CallSettings::embeddedDialer() && ZoomConnection::isConnected(), 404);
        $number = preg_replace('/[^\d+]/', '', (string) ($lead->phone_e164 ?: $lead->phone));
        abort_if($number === '', 422);

        CallIntent::create(['lead_id' => $lead->id, 'user_id' => $request->user()->id, 'number' => $number]);

        return response()->json(['number' => $number]);
    }
}
