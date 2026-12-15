<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\GovernmentCommitment;
use App\Models\GovernmentProposal;
use App\Models\Setting;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sección "Gobierno": promesas de campaña de la gestión en funciones y el
 * seguimiento de su cumplimiento. Todo (promesas, fuentes, compromisos y estados)
 * se edita desde el admin.
 */
class GovernmentController extends Controller
{
    private const SOURCE_TYPES = ['video', 'web', 'interview'];

    // ─── Público ─────────────────────────────────────────────────────────────

    public function index(): JsonResponse
    {
        if (Setting::get('section_gobierno_enabled', '0') !== '1') {
            abort(404);
        }

        return response()->json(['data' => $this->proposals()]);
    }

    // ─── Admin: promesas ─────────────────────────────────────────────────────

    public function adminIndex(): JsonResponse
    {
        return response()->json(['data' => $this->proposals()]);
    }

    public function storeProposal(Request $request): JsonResponse
    {
        $data = $this->validateProposal($request, creating: true);
        $data['order'] ??= (int) GovernmentProposal::max('order') + 1;

        $proposal = GovernmentProposal::create($data);

        return response()->json(['data' => $this->serializeProposal($proposal->load('commitments'))], 201);
    }

    public function updateProposal(Request $request, int $id): JsonResponse
    {
        $proposal = GovernmentProposal::findOrFail($id);
        $proposal->update($this->validateProposal($request, creating: false));

        return response()->json(['data' => $this->serializeProposal($proposal->fresh('commitments'))]);
    }

    public function destroyProposal(int $id): JsonResponse
    {
        GovernmentProposal::findOrFail($id)->delete();

        return response()->json(['message' => 'Promesa eliminada']);
    }

    // ─── Admin: compromisos / objetivos ──────────────────────────────────────

    public function storeCommitment(Request $request, int $proposalId): JsonResponse
    {
        $proposal = GovernmentProposal::findOrFail($proposalId);
        $data = $this->validateCommitment($request, creating: true);
        $data['order'] ??= (int) $proposal->commitments()->max('order') + 1;

        $commitment = $proposal->commitments()->create($data);

        return response()->json(['data' => $this->serializeCommitment($commitment->fresh())], 201);
    }

    public function updateCommitment(Request $request, int $id): JsonResponse
    {
        $commitment = GovernmentCommitment::findOrFail($id);
        $data = $this->validateCommitment($request, creating: false, current: $commitment);
        $commitment->update($data);

        return response()->json(['data' => $this->serializeCommitment($commitment->fresh())]);
    }

    public function destroyCommitment(int $id): JsonResponse
    {
        GovernmentCommitment::findOrFail($id)->delete();

        return response()->json(['message' => 'Compromiso eliminado']);
    }

    // ─── Validación ──────────────────────────────────────────────────────────

    private function validateProposal(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes|required';

        $this->validate($request, [
            'area'                  => "{$req}|string|max:100",
            'title'                 => "{$req}|string|max:255",
            'no_commitments_reason' => 'sometimes|nullable|string|max:2000',
            'order'                 => 'sometimes|integer|min:0',
            'sources'               => 'sometimes|nullable|array|max:50',
            'sources.*.type'        => 'required|in:' . implode(',', self::SOURCE_TYPES),
            'sources.*.title'       => 'nullable|string|max:500',
            'sources.*.speaker'     => 'nullable|string|max:150',
            'sources.*.role'        => 'nullable|string|max:255',
            'sources.*.quote'       => 'nullable|string|max:10000',
            'sources.*.note'        => 'nullable|string|max:5000',
            'sources.*.outlet'      => 'nullable|string|max:150',
            'sources.*.date'        => 'nullable|date_format:Y-m-d',
            'sources.*.url'         => 'nullable|url|max:500',
            'sources.*.url_label'   => 'nullable|string|max:150',
            'sources.*.archive_url' => 'nullable|url|max:500',
            'sources.*.ref_url'     => 'nullable|url|max:500',
            'sources.*.image'       => ['nullable', 'string', 'max:500', 'regex:#^(/|https?://)#'],
            'sources.*.comment'     => 'nullable|boolean',
        ]);

        $data = $request->only(['area', 'title', 'no_commitments_reason', 'order']);
        foreach (['area', 'title', 'no_commitments_reason'] as $k) {
            if (array_key_exists($k, $data) && is_string($data[$k])) {
                $data[$k] = trim($data[$k]) === '' ? null : trim($data[$k]);
            }
        }
        if ($request->has('sources')) {
            $data['sources'] = array_values(array_map(fn (array $s) => $this->cleanSource($s), $request->input('sources') ?? []));
        }

        return $data;
    }

    /** Descarta campos desconocidos y vacíos de una fuente. */
    private function cleanSource(array $s): array
    {
        $keys = ['type', 'title', 'speaker', 'role', 'quote', 'note', 'outlet', 'date', 'url', 'url_label', 'archive_url', 'ref_url', 'image', 'comment'];
        $out = [];
        foreach ($keys as $k) {
            $v = $s[$k] ?? null;
            if ($k === 'comment') {
                if (filter_var($v, FILTER_VALIDATE_BOOL)) {
                    $out[$k] = true;
                }
                continue;
            }
            if (is_string($v)) {
                $v = trim($v);
            }
            if ($v !== null && $v !== '') {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    private function validateCommitment(Request $request, bool $creating, ?GovernmentCommitment $current = null): array
    {
        $req = $creating ? 'required' : 'sometimes|required';

        $this->validate($request, [
            'kind'                   => "{$req}|in:" . implode(',', GovernmentCommitment::KINDS),
            'description'            => "{$req}|string|max:2000",
            'metric_value'           => 'sometimes|nullable|numeric',
            'metric_unit'            => 'sometimes|nullable|string|max:255',
            'deadline'               => 'sometimes|nullable|string|max:255',
            'due_date'               => 'sometimes|nullable|date_format:Y-m-d',
            'order'                  => 'sometimes|integer|min:0',
            'status'                 => 'sometimes|in:' . implode(',', GovernmentCommitment::STATUSES),
            'status_date'            => 'sometimes|nullable|date_format:Y-m-d',
            'status_note'            => 'sometimes|nullable|string|max:2000',
            'evidence_links'         => 'sometimes|nullable|array|max:10',
            'evidence_links.*.url'   => 'required|url|max:500',
            'evidence_links.*.label' => 'nullable|string|max:120',
        ]);

        $data = $request->only([
            'kind', 'description', 'metric_value', 'metric_unit', 'deadline', 'due_date', 'order',
            'status', 'status_date', 'status_note', 'evidence_links',
        ]);
        foreach (['description', 'metric_unit', 'deadline', 'status_note'] as $k) {
            if (array_key_exists($k, $data) && is_string($data[$k])) {
                $data[$k] = trim($data[$k]) === '' ? null : trim($data[$k]);
            }
        }
        if (array_key_exists('evidence_links', $data) && $data['evidence_links'] !== null) {
            $data['evidence_links'] = array_values(array_map(
                fn (array $l) => ['url' => $l['url'], 'label' => isset($l['label']) && trim($l['label']) !== '' ? trim($l['label']) : null],
                $data['evidence_links'],
            ));
        }

        // Un compromiso cumplido o incumplido necesita la fecha en que pasó: con ella se
        // calcula el retraso respecto de la fecha límite. Volver a pendiente la limpia.
        $status = $data['status'] ?? $current?->status ?? 'pending';
        $statusDate = array_key_exists('status_date', $data) ? $data['status_date'] : $current?->status_date;
        if ($status === 'pending') {
            if (array_key_exists('status', $data)) {
                $data['status_date'] = null;
            }
        } elseif ($statusDate === null) {
            abort(response()->json([
                'error'   => 'Datos inválidos',
                'details' => ['status_date' => ['Indicá la fecha en que se cumplió o se incumplió.']],
            ], 422));
        }

        return $data;
    }

    // ─── Serialización ───────────────────────────────────────────────────────

    private function proposals(): array
    {
        return GovernmentProposal::with('commitments')
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->map(fn (GovernmentProposal $p) => $this->serializeProposal($p))
            ->values()
            ->all();
    }

    private function serializeProposal(GovernmentProposal $p): array
    {
        return [
            'id'                    => $p->id,
            'area'                  => $p->area,
            'title'                 => $p->title,
            'order'                 => $p->order,
            'no_commitments_reason' => $p->no_commitments_reason,
            'sources'               => $p->sources ?? [],
            'commitments'           => $p->commitments->map(fn ($c) => $this->serializeCommitment($c))->values(),
        ];
    }

    private function serializeCommitment(GovernmentCommitment $c): array
    {
        return [
            'id'             => $c->id,
            'kind'           => $c->kind,
            'description'    => $c->description,
            'metric_value'   => $c->metric_value,
            'metric_unit'    => $c->metric_unit,
            'deadline'       => $c->deadline,
            'due_date'       => $c->due_date?->toDateString(),
            'order'          => $c->order,
            'status'         => $c->status,
            'status_date'    => $c->status_date?->toDateString(),
            'status_note'    => $c->status_note,
            'evidence_links' => $c->evidence_links ?? [],
        ];
    }
}
