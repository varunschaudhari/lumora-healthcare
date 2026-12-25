<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Access\ClientAccess;
use App\Services\Worklist\DueDates;
use App\Services\Worklist\Worklist;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The worklist: what each person should do next, most urgent first.
 * Tabs: Mine, Unassigned, Everyone (admins) and Waiting for the practice.
 */
class WorklistController extends Controller
{
    public function __construct(
        private readonly ClientAccess $access,
        private readonly Worklist $worklist,
        private readonly DueDates $dates,
    ) {}

    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $practices = $this->access->clients($user)->orderBy('name')->get(['id', 'name', 'code']);

        $tabs = $user->isAdmin() ? Worklist::TABS : array_values(array_diff(Worklist::TABS, ['everyone']));
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in($tabs)],
            'practice' => ['nullable', 'string', Rule::in($practices->pluck('id')->all())],
            'employee' => ['nullable', 'string', 'max:30'],
        ]);
        $tab = $filters['tab'] ?? 'mine';
        $employee = $user->isAdmin() && $tab === 'everyone' ? ($filters['employee'] ?? null) : null;

        $records = $this->worklist->tab($user, $tab, $filters['practice'] ?? null, $employee)
            ->paginate(Worklist::PER_PAGE)
            ->withQueryString()
            ->through(fn (VerificationRecord $record): array => $this->worklist->row($record, $user));

        return Inertia::render('worklist/index', [
            'records' => $records,
            'tab' => $tab,
            'tabs' => $tabs,
            'filters' => ['practice' => $filters['practice'] ?? null, 'employee' => $employee],
            'summary' => $this->worklist->summary($user),
            'today' => $this->dates->today()->toDateString(),
            'practices' => $practices->map(fn (Client $client): array => ['id' => $client->id, 'name' => $client->name, 'code' => $client->code]),
            // Who an admin can assign work to: active staff, with the practices they can see.
            'staff' => $user->isAdmin() ? $this->worklist->assignableStaff() : [],
        ]);
    }
}
