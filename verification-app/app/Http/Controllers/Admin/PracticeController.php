<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PracticeRequest;
use App\Models\Client;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins only: the dental practices (clients). Practices are deactivated, never deleted.
 */
class PracticeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('settings/practices/index', [
            'practices' => Client::query()
                ->withCount(['users as employees_count' => fn ($q) => $q->where('is_active', true)])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'city', 'state', 'timezone', 'is_active']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('settings/practices/form', [
            'practice' => null,
            'timezones' => PracticeRequest::TIMEZONES,
        ]);
    }

    public function store(PracticeRequest $request): RedirectResponse
    {
        $client = Client::create($request->validated());
        $this->audit->record('client.created', $client, clientId: $client->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $client->name])]);

        return to_route('settings.practices.index');
    }

    public function edit(Client $client): Response
    {
        return Inertia::render('settings/practices/form', [
            'practice' => $client,
            'timezones' => PracticeRequest::TIMEZONES,
        ]);
    }

    public function update(PracticeRequest $request, Client $client): RedirectResponse
    {
        $client->fill($request->validated())->save();

        $changes = AuditLogger::changesOf($client);
        if ($changes !== []) {
            $this->audit->record('client.updated', $client, clientId: $client->id, changes: $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('settings.practices.index');
    }

    public function deactivate(Client $client): RedirectResponse
    {
        $client->forceFill(['is_active' => false])->save();
        $this->audit->record('client.deactivated', $client, clientId: $client->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deactivated. Its records are kept.', ['name' => $client->name])]);

        return back();
    }

    public function reactivate(Client $client): RedirectResponse
    {
        $client->forceFill(['is_active' => true])->save();
        $this->audit->record('client.reactivated', $client, clientId: $client->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name reactivated.', ['name' => $client->name])]);

        return back();
    }
}
