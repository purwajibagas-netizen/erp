<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CompanyProfileController extends Controller
{
    public function show(): JsonResponse
    {
        Gate::authorize('organization.profile.view');

        $profile = CompanyProfile::query()->with('baseCurrency')->first();

        return $this->success(['profile' => $profile]);
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize('organization.profile.manage');

        $validated = $request->validate([
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:64'],
            'base_currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'address' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'logo_path' => ['nullable', 'string', 'max:255'],
            'timezone' => ['required', 'timezone'],
            'fiscal_year_start_month' => ['nullable', 'integer', 'between:1,12'],
        ]);

        $idr = Currency::query()->where('code', 'IDR')->where('is_active', true)->firstOrFail();
        abort_if(isset($validated['base_currency_id']) && (int) $validated['base_currency_id'] !== (int) $idr->id, 422, 'Base Currency perusahaan ditetapkan IDR.');
        $validated['base_currency_id'] = $idr->id;

        $profile = CompanyProfile::query()->firstOrNew(['singleton_key' => 1]);
        $profile->fill($validated);
        $profile->save();
        $profile->load('baseCurrency');

        return $this->success(['profile' => $profile]);
    }

    private function success(array $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => ['timestamp' => now()->toISOString()],
        ], $status);
    }
}
