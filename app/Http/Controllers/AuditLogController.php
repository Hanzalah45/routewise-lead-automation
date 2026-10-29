<?php

namespace App\Http\Controllers;

use App\Queries\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only history of security-relevant actions in the current workspace. There is no way to edit or delete a row here. */
class AuditLogController extends Controller
{
    public function index(Request $request, AuditTrail $trail): View
    {
        $area = $trail->prefix((string) $request->query('area'));

        return view('audit.index', ['entries' => $trail->page($area), 'area' => $area]);
    }
}
