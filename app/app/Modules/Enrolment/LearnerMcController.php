<?php

declare(strict_types=1);

namespace App\Modules\Enrolment;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Centralized Master-Detail Learner MC Hub (/my-learning and /my-learning/{enrolment}).
 */
final class LearnerMcController
{
    public function __construct(private LearnerMcHubService $hub) {}

    public function index(Request $request)
    {
        $data = $this->hub->listForUser((int) $request->user()->id);
        $rows = $data['rows'];

        // Optional URL query pre-filters (used by backward-compatible redirects & toolbar quick-filter)
        $depositFilter = (string) $request->query('deposit', '');
        if ($depositFilter === 'undeposited') {
            $rows = $rows->where('is_undeposited_credit', true)->values();
        } elseif ($depositFilter !== '') {
            $rows = $rows->where('deposit_state', $depositFilter)->values();
        }

        $statusFilter = (string) $request->query('status', '');
        if ($statusFilter !== '') {
            $allowed = array_filter(explode(',', $statusFilter));
            $rows = $rows->whereIn('lifecycle', $allowed)->values();
        }

        if ($request->query('feedback') === 'pending') {
            $rows = $rows->filter(fn ($r) => in_array($r->lifecycle, ['completed', 'credential_issued', 'credit_earned', 'deposit_submitted', 'deposited'], true) && ! $r->has_feedback)->values();
        }

        $perPage = (int) config('ui.cards_per_page_desktop', 12);
        $page = max(1, (int) $request->query('page', 1));
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('student.learning.index', [
            'rows' => $paginator,
            'allCount' => $data['rows']->count(),
            'kpis' => $data['kpis'],
            'actionsNeeded' => $data['actionsNeeded'],
            'depositFilter' => $depositFilter,
            'statusFilter' => $statusFilter,
            'feedbackPending' => $request->query('feedback') === 'pending',
        ]);
    }

    public function show(Request $request, int $enrolment)
    {
        $detail = $this->hub->detailForUser((int) $request->user()->id, $enrolment);
        $validTabs = ['overview', 'results', 'credential', 'credit', 'transfer', 'documents', 'feedback'];
        $activeTab = in_array((string) $request->query('tab'), $validTabs, true)
            ? (string) $request->query('tab')
            : 'overview';

        return view('student.learning.show', $detail + [
            'activeTab' => $activeTab,
        ]);
    }
}
