<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\UsageRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class UsageController extends Controller
{
    public function index(Request $request)
    {
        $from = now()->startOfMonth();

        return Inertia::render('Admin/Usage', [
            'byUser' => UsageRecord::with('team')->where('created_at', '>=', $from)
                ->select('user_id', DB::raw('SUM(prompt_tokens) as prompt_tokens'), DB::raw('SUM(completion_tokens) as completion_tokens'), DB::raw('SUM(cost_usd) as cost_usd'), DB::raw('COUNT(*) as calls'))
                ->groupBy('user_id')->get()->map(fn ($r) => $r->toArray() + ['user' => optional(User::find($r->user_id))->name]),
            'byModel' => UsageRecord::where('created_at', '>=', $from)
                ->select('provider', 'model', DB::raw('SUM(prompt_tokens + completion_tokens) as tokens'), DB::raw('SUM(cost_usd) as cost_usd'), DB::raw('COUNT(*) as calls'))
                ->groupBy('provider', 'model')->orderByDesc('tokens')->get(),
            'byDay' => UsageRecord::where('created_at', '>=', now()->subDays(30))
                ->select(DB::raw('DATE(created_at) as day'), DB::raw('SUM(cost_usd) as cost_usd'), DB::raw('SUM(prompt_tokens + completion_tokens) as tokens'))
                ->groupBy('day')->orderBy('day')->get(),
        ]);
    }

    public function audit()
    {
        return Inertia::render('Admin/Audit', [
            'logs' => AuditLog::with('user:id,name')->latest()->paginate(50),
        ]);
    }

    public function exportAudit()
    {
        $rows = AuditLog::with('user:id,email')->latest()->take(5000)->get();
        $csv = "time,user,action,target,ip\n";
        foreach ($rows as $r) {
            $csv .= implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', [$r->created_at, $r->user?->email, $r->action, $r->target, $r->ip]))."\n";
        }

        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="audit-log.csv"']);
    }
}
