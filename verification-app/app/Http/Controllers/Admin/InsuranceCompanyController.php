<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InsuranceCompanyRequest;
use App\Models\InsuranceCompany;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins only: the shared list of insurance companies (payers) and their aliases.
 */
class InsuranceCompanyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('settings/insurance-companies/index', [
            'companies' => InsuranceCompany::query()
                ->withCount('aliases')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(['id', 'name', 'default_payer_id', 'phone', 'is_active']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('settings/insurance-companies/form', ['company' => null]);
    }

    public function store(InsuranceCompanyRequest $request): RedirectResponse
    {
        $company = DB::transaction(function () use ($request): InsuranceCompany {
            $company = InsuranceCompany::create(Arr::except($request->validated(), ['aliases']));
            $this->syncAliases($company, $request->validated('aliases'));
            $this->audit->record('insurance_company.created', $company, meta: ['aliases' => count($request->validated('aliases'))]);

            return $company;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $company->name])]);

        return to_route('settings.insurance-companies.index');
    }

    public function edit(InsuranceCompany $insuranceCompany): Response
    {
        return Inertia::render('settings/insurance-companies/form', [
            'company' => [
                ...$insuranceCompany->only(['id', 'name', 'default_payer_id', 'phone', 'website', 'claims_address', 'notes', 'is_active']),
                'aliases' => $insuranceCompany->aliases->pluck('alias')->values(),
            ],
        ]);
    }

    public function update(InsuranceCompanyRequest $request, InsuranceCompany $insuranceCompany): RedirectResponse
    {
        DB::transaction(function () use ($request, $insuranceCompany): void {
            $insuranceCompany->fill(Arr::except($request->validated(), ['aliases']))->save();
            $changes = AuditLogger::changesOf($insuranceCompany);

            $oldAliases = $insuranceCompany->aliases->pluck('alias')->sort()->values()->all();
            /** @var array<int, string> $aliases */
            $aliases = $request->validated('aliases');
            $this->syncAliases($insuranceCompany, $aliases);
            $newAliases = collect($aliases)->sort()->values()->all();
            if ($oldAliases !== $newAliases) {
                $changes['aliases'] = ['old' => $oldAliases, 'new' => $newAliases];
            }

            if ($changes !== []) {
                $this->audit->record('insurance_company.updated', $insuranceCompany, changes: $changes);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('settings.insurance-companies.index');
    }

    public function deactivate(InsuranceCompany $insuranceCompany): RedirectResponse
    {
        $insuranceCompany->forceFill(['is_active' => false])->save();
        $this->audit->record('insurance_company.deactivated', $insuranceCompany);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deactivated.', ['name' => $insuranceCompany->name])]);

        return back();
    }

    public function reactivate(InsuranceCompany $insuranceCompany): RedirectResponse
    {
        $insuranceCompany->forceFill(['is_active' => true])->save();
        $this->audit->record('insurance_company.reactivated', $insuranceCompany);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name reactivated.', ['name' => $insuranceCompany->name])]);

        return back();
    }

    /**
     * @param  array<int, string>  $aliases
     */
    private function syncAliases(InsuranceCompany $company, array $aliases): void
    {
        $company->aliases()->delete();

        foreach ($aliases as $alias) {
            if (InsuranceCompany::normalize($alias) !== $company->normalized_name) {
                $company->aliases()->create(['alias' => $alias]);
            }
        }

        $company->unsetRelation('aliases');
    }
}
