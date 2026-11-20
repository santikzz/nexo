<?php

namespace App\Http\Controllers;

use App\Http\Traits\HasTableFilters;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Administration → Audit log (admin.audit, enforced by the route). Read-only:
 * entries are written by AuditLog::record() and never edited or deleted here.
 */
class AuditLogController extends Controller
{
    use HasTableFilters;

    // an action is "{category}.{event}"; the filter narrows by category
    private const CATEGORIES = ['user', 'role', 'project', 'document', 'folder', 'prompt', 'vault', 'settings', 'api_token'];

    public function index(Request $request)
    {
        $validated = $request->validate([
            'category' => ['nullable', Rule::in(self::CATEGORIES)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = AuditLog::query()
            ->when($validated['category'] ?? null, fn ($query, string $category) => $query->where('action', 'like', "{$category}.%"))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $query = $this->applySearch($query, $request, ['actor_name', 'subject_label']);

        $logs = $query->paginate($this->getPaginationParams($request)['per_page'])
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->actor_name,
                'subject' => $log->subject_label,
                'changes' => $log->changes,
                'ip' => $log->ip,
                'created_at' => $log->created_at,
            ]);

        return Inertia::render('dashboard/admin/audit', [
            'logs' => $logs,
            'filters' => $this->getFilterValues($request, ['search', 'category', 'per_page']),
            'categories' => self::CATEGORIES,
        ]);
    }
}
