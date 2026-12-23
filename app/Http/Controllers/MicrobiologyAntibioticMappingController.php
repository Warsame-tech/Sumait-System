<?php

namespace App\Http\Controllers;

use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;
use Throwable;

class MicrobiologyAntibioticMappingController extends PathologyComponentController
{
    protected const MODULE = 'antibiotic-mappings';

    public function bulk(Request $request): JsonResponse
    {
        $this->authorizeAction($request, 'can_view');
        try {
            $data = Validator::make($request->all(), [
                'microbiology_organism_id' => ['required', 'integer', 'exists:microbiology_organisms,id'],
                'microbiology_method_id' => ['required', 'integer', 'exists:microbiology_methods,id'],
                'lab_sample_id' => ['nullable', 'integer', 'exists:lab_samples,id'],
                'rows' => ['required', 'array', 'min:1', 'max:100'], 'rows.*' => ['required', 'array'],
                'rows.*.id' => ['nullable', 'integer', 'distinct', 'exists:microbiology_antibiotic_mappings,id'],
                'rows.*.microbiology_antibiotic_id' => ['required', 'integer', 'distinct', 'exists:microbiology_antibiotics,id'],
            ])->validate();
            // Each complete row is validated by the same service as single-record CRUD.
            $data['rows'] = $request->input('rows');
            $ids = DB::transaction(function () use ($data, $request) {
                $ids = [];
                foreach ($data['rows'] as $index => $row) {
                    try {
                        $id = $row['id'] ?? null;
                        if ($id) {
                            $current = \App\Models\MicrobiologyAntibioticMapping::lockForUpdate()->findOrFail($id);
                            if ($current->microbiology_organism_id !== (int) $data['microbiology_organism_id'] || $current->microbiology_method_id !== (int) $data['microbiology_method_id']
                                || $current->lab_sample_id !== (isset($data['lab_sample_id']) ? (int) $data['lab_sample_id'] : null)) {
                                throw ValidationException::withMessages(['id' => 'This mapping belongs to a different organism, method, or specimen. Load the matching context before editing.']);
                            }
                        }
                        $input = array_replace($row, ['microbiology_organism_id' => $data['microbiology_organism_id'],
                            'microbiology_method_id' => $data['microbiology_method_id'], 'lab_sample_id' => $data['lab_sample_id'] ?? null]);
                        $ids[] = $this->configuration->save(static::MODULE, $input, $request->user(), $id)->id;
                    } catch (ValidationException $error) {
                        $errors = [];
                        foreach ($error->errors() as $field => $messages) $errors['rows.'.$index.'.'.$field] = $messages;
                        throw ValidationException::withMessages($errors);
                    }
                }
                return $ids;
            }, 3);
            return response()->json(['success' => true, 'message' => 'All selected susceptibility configurations were saved together.', 'ids' => $ids]);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }
}
