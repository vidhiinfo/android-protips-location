<?php

namespace App\Http\Controllers;

use App\Models\GovDepartment;

/** Directory of departments / district authorities / implementing agencies (MPLADS → Departments). */
class GovDepartmentController extends SimpleCrudController
{
    protected string $model = GovDepartment::class;

    protected string $module = 'mplads';

    protected string $routeName = 'departments';

    protected string $title = 'Government Departments';

    protected string $singular = 'Department';

    protected array $search = ['name', 'officer_name', 'officer_designation', 'email', 'phone'];

    protected array $filters = ['dept_type', 'state_id'];

    protected string $orderBy = 'name';

    protected string $orderDir = 'asc';

    protected function fields(): array
    {
        return [
            'name' => ['label' => 'Department / office name', 'rules' => 'required|string|max:200', 'list' => true],
            'dept_type' => ['label' => 'Type', 'type' => 'lookup:gov_dept_type', 'rules' => 'nullable', 'list' => true],
            'officer_name' => ['label' => 'Officer name', 'rules' => 'nullable|string|max:150', 'list' => true],
            'officer_designation' => ['label' => 'Officer designation (used in "To" of letters)', 'rules' => 'nullable|string|max:150', 'list' => true],
            'phone' => ['label' => 'Phone', 'type' => 'tel', 'rules' => 'nullable|string|max:30', 'list' => true],
            'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:150'],
            'state_id' => ['label' => 'State', 'type' => 'state', 'rules' => 'nullable', 'list' => true],
            'district_id' => ['label' => 'District', 'type' => 'district', 'rules' => 'nullable', 'list' => true],
            'block_id' => ['label' => 'Block / Mandal', 'type' => 'block', 'rules' => 'nullable'],
            'address' => ['label' => 'Address (printed on letters)', 'type' => 'textarea', 'rules' => 'nullable|string|max:1000'],
            'notes' => ['label' => 'Notes', 'type' => 'textarea', 'rules' => 'nullable|string|max:2000'],
        ];
    }
}
