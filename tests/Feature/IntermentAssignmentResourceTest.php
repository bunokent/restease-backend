<?php

use App\Http\Resources\IntermentAssignmentResource;
use App\Models\DeceasedProfile;
use App\Models\FuneralCase;
use App\Models\IntermentAssignment;
use Illuminate\Http\Request;

test('it exposes the deceased name from the loaded funeral case', function () {
    $deceased = new DeceasedProfile([
        'f_name' => 'Juan',
        'l_name' => 'Dela Cruz',
    ]);

    $case = new FuneralCase([
        'case_number' => 'FC-2026-001',
    ]);
    $case->setRelation('deceasedProfile', $deceased);

    $assignment = new IntermentAssignment([
        'status' => IntermentAssignment::STATUS_ASSIGNED,
    ]);
    $assignment->setRelation('funeralCase', $case);

    $data = (new IntermentAssignmentResource($assignment))
        ->toArray(Request::create('/'));

    expect($data)
        ->toHaveKey('deceased_name')
        ->and($data['deceased_name'])->toBe('Juan Dela Cruz');
});

test('it returns a null deceased name when the case has no deceased profile', function () {
    $case = new FuneralCase([
        'case_number' => 'FC-2026-002',
    ]);
    $case->setRelation('deceasedProfile', null);

    $assignment = new IntermentAssignment([
        'status' => IntermentAssignment::STATUS_ASSIGNED,
    ]);
    $assignment->setRelation('funeralCase', $case);

    $data = (new IntermentAssignmentResource($assignment))
        ->toArray(Request::create('/'));

    expect($data)
        ->toHaveKey('deceased_name')
        ->and($data['deceased_name'])->toBeNull();
});
