<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DocumentSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DocumentSequenceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('organization.document-sequences.view');

        $query = DocumentSequence::query()
            ->with(['branch:id,code,name', 'financialYear:id,name,start_date,end_date']);

        if ($request->filled('document_type')) {
            $query->where('document_type', $request->string('document_type')->toString());
        }
        if ($request->filled('branch_id')) {
            $branchId = $request->integer('branch_id');
            $query->where(function ($scope) use ($branchId): void {
                $scope->where('branch_id', $branchId)->orWhereNull('branch_id');
            });
        }
        if ($request->filled('financial_year_id')) {
            $query->where('financial_year_id', $request->integer('financial_year_id'));
        }

        $sequences = $query->orderBy('document_type')->orderByRaw('branch_id IS NULL')->paginate(25);

        return response()->json([
            'success' => true,
            'data' => $sequences->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $sequences->currentPage(),
                    'per_page' => $sequences->perPage(),
                    'last_page' => $sequences->lastPage(),
                    'total' => $sequences->total(),
                ],
                'timestamp' => now()->toISOString(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('organization.document-sequences.manage');

        $validated = $request->validate([
            'document_type' => ['required', 'string', 'max:64', 'alpha_dash'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'financial_year_id' => ['required', 'integer', 'exists:financial_years,id'],
            'prefix' => ['required', 'string', 'max:32'],
            'period_format' => ['sometimes', 'string', 'in:year,month,none'],
            'reset_policy' => ['sometimes', 'string', 'in:year'],
            'next_number' => ['sometimes', 'integer', 'min:1'],
            'padding' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // Empty form inputs arrive as null; drop them so the schema defaults
        // below apply instead of writing null into NOT NULL columns.
        $validated = array_filter($validated, static fn ($value): bool => $value !== null);

        // Apply the schema defaults explicitly so the response reflects the
        // stored configuration instead of relying on database defaults that
        // Eloquent does not re-read after insert.
        $validated += [
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 1,
            'padding' => 6,
            'is_active' => true,
        ];

        $this->ensureScopeIsAvailable($validated);

        $sequence = DocumentSequence::query()->create($validated);

        return response()->json([
            'success' => true,
            'data' => ['document_sequence' => $sequence],
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }

    public function show(DocumentSequence $documentSequence): JsonResponse
    {
        Gate::authorize('organization.document-sequences.view');

        $documentSequence->load(['branch:id,code,name', 'financialYear:id,name,start_date,end_date']);

        return response()->json([
            'success' => true,
            'data' => ['document_sequence' => $documentSequence],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }

    public function update(Request $request, DocumentSequence $documentSequence): JsonResponse
    {
        Gate::authorize('organization.document-sequences.manage');

        // Scope fields (document_type, branch_id, financial_year_id) are
        // immutable: moving an existing sequence would silently re-key numbers
        // already issued under the old scope.
        $validated = $request->validate([
            'prefix' => ['sometimes', 'string', 'max:32'],
            'period_format' => ['sometimes', 'string', 'in:year,month,none'],
            'reset_policy' => ['sometimes', 'string', 'in:year'],
            'next_number' => ['sometimes', 'integer', 'min:1'],
            'padding' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // Empty form inputs arrive as null; drop them so they never overwrite
        // the stored configuration with a null value.
        $validated = array_filter($validated, static fn ($value): bool => $value !== null);

        $updatedSequence = DB::transaction(function () use ($documentSequence, $validated): DocumentSequence {
            // Use the same row lock as DocumentNumberService::next(). This
            // serializes administrative counter changes with live allocations
            // and prevents a stale route-bound model from rewinding the counter.
            $lockedSequence = DocumentSequence::query()
                ->whereKey($documentSequence->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('next_number', $validated)
                && $validated['next_number'] < $lockedSequence->next_number
            ) {
                throw ValidationException::withMessages([
                    'next_number' => 'Nomor berikutnya tidak boleh lebih kecil dari nomor yang sudah terpakai.',
                ]);
            }

            $scope = array_merge([
                'document_type' => $lockedSequence->document_type,
                'branch_id' => $lockedSequence->branch_id,
                'financial_year_id' => $lockedSequence->financial_year_id,
            ], $validated);

            $this->ensureScopeIsAvailable($scope, $lockedSequence->id);

            $lockedSequence->update($validated);

            return $lockedSequence->fresh();
        });

        return response()->json([
            'success' => true,
            'data' => ['document_sequence' => $updatedSequence],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }

    /**
     * Mirror the effective_scope unique index before writing so conflicts
     * surface as validation errors instead of a query exception.
     */
    private function ensureScopeIsAvailable(array $attributes, ?int $exceptId = null): void
    {
        $duplicate = DocumentSequence::query()
            ->where('document_type', $attributes['document_type'])
            ->where('financial_year_id', $attributes['financial_year_id'])
            ->where('period_format', $attributes['period_format'] ?? 'year')
            ->where('reset_policy', $attributes['reset_policy'] ?? 'year')
            ->when(
                ($attributes['branch_id'] ?? null) !== null,
                fn ($query) => $query->where('branch_id', $attributes['branch_id']),
                fn ($query) => $query->whereNull('branch_id')
            )
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'document_type' => 'Sequence dengan cakupan document type, cabang, tahun buku, format periode, dan kebijakan reset tersebut sudah ada.',
            ]);
        }
    }
}
