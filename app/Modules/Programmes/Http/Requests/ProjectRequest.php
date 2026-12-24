<?php

namespace App\Modules\Programmes\Http\Requests;

use App\Modules\Programmes\Enums\Sector;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shared by the web and API controllers: one set of validation rules. */
class ProjectRequest extends FormRequest
{
    /** Runs before validation, so a user without permission gets 403, not 422. */
    public function authorize(): bool
    {
        $project = $this->route('project');
        if ($project) {
            abort_unless($this->user()->canSeeProjectOffice($project->office_id), 404);

            return $this->user()->can('update', $project);
        }

        return $this->user()->can('create', \App\Modules\Programmes\Models\Project::class);
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:200'],
            'office_id' => [$required, 'integer', Rule::in($this->user()->visibleOfficeIds())],
            'sector' => [$required, Rule::enum(Sector::class)],
            // Donors now come from grant allocations; the free-text name is optional (older API clients).
            'donor_name' => ['nullable', 'string', 'max:150'],
            'start_date' => [$required, 'date'],
            'end_date' => [$required, 'date', 'after:start_date'],
            'budget' => [$required, 'numeric', 'min:0', 'max:9999999999'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
