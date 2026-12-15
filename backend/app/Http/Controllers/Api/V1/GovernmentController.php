<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GovernmentCommitment;
use App\Models\GovernmentProposal;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sección "Gobierno": promesas de campaña de la gestión en funciones y el
 * seguimiento de su cumplimiento. La carga del análisis se hace por SQL (ver
 * skill election-proposals-commitments); desde el admin solo se actualiza el
 * estado de cada compromiso.
 */
class GovernmentController extends Controller
{
    public function index(): JsonResponse
    {
        if (Setting::get('section_gobierno_enabled', '0') !== '1') {
            abort(404);
        }

        return response()->json(['data' => $this->proposals()]);
    }

    public function adminIndex(): JsonResponse
    {
        return response()->json(['data' => $this->proposals()]);
    }

    public function updateCommitment(Request $request, int $id): JsonResponse
    {
        $commitment = GovernmentCommitment::findOrFail($id);

        $this->validate($request, [
            'status'                 => 'sometimes|in:' . implode(',', GovernmentCommitment::STATUSES),
            'status_date'            => 'sometimes|nullable|date',
            'status_note'            => 'sometimes|nullable|string|max:2000',
            'evidence_links'         => 'sometimes|nullable|array|max:10',
            'evidence_links.*.url'   => 'required|url|max:500',
            'evidence_links.*.label' => 'nullable|string|max:120',
        ]);

        $data = $request->only(['status', 'status_date', 'status_note', 'evidence_links']);
        if (array_key_exists('evidence_links', $data) && $data['evidence_links'] !== null) {
            $data['evidence_links'] = array_values(array_map(
                fn (array $l) => ['url' => $l['url'], 'label' => isset($l['label']) && trim($l['label']) !== '' ? trim($l['label']) : null],
                $data['evidence_links'],
            ));
        }

        $commitment->update($data);

        return response()->json(['data' => $this->serializeCommitment($commitment->fresh())]);
    }

    private function proposals(): array
    {
        return GovernmentProposal::with('commitments')
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->map(fn (GovernmentProposal $p) => [
                'id'                    => $p->id,
                'area'                  => $p->area,
                'title'                 => $p->title,
                'no_commitments_reason' => $p->no_commitments_reason,
                'sources'               => $p->sources ?? [],
                'commitments'           => $p->commitments->map(fn ($c) => $this->serializeCommitment($c))->values(),
            ])
            ->values()
            ->all();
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
            'status'         => $c->status,
            'status_date'    => $c->status_date?->toDateString(),
            'status_note'    => $c->status_note,
            'evidence_links' => $c->evidence_links ?? [],
        ];
    }
}
