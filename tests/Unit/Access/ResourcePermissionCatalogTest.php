<?php

use Modules\Access\Services\ResourcePermissionCatalog;

it('uses exact resource actions and limits convenience grants to registered scopes', function () {
    $catalog = new ResourcePermissionCatalog;
    expect($catalog->eligibleGrants('access.roles.view'))->toBe(['access.roles.view', 'access.roles.manage', 'access.roles.*'])
        ->and($catalog->eligibleGrants('access.roles.create'))->toBe(['access.roles.create', 'access.roles.manage', 'access.roles.*'])
        ->and($catalog->eligibleGrants('access.role_assignments.revoke'))->toBe(['access.role_assignments.revoke', 'access.role_assignments.*'])
        ->and($catalog->eligibleGrants('access.roles.delete'))->toBe([])
        ->and($catalog->eligibleGrants('access.roles.*'))->toBe([])
        ->and($catalog->eligibleGrants('access.roles.manage'))->toBe([])
        ->and($catalog->eligibleGrants('access.unknown.view'))->toBe([])
        ->and($catalog->eligibleGrants('access.roles.VIEW'))->toBe([]);
});

it('distinguishes explicit registered grants from route requirements', function () {
    $catalog = new ResourcePermissionCatalog;
    expect($catalog->registeredGrant('access.roles.manage'))->toBeTrue()
        ->and($catalog->registeredGrant('access.roles.*'))->toBeTrue()
        ->and($catalog->registeredGrant('access.roles.view'))->toBeTrue()
        ->and($catalog->registeredGrant('access.role_assignments.revoke'))->toBeTrue()
        ->and($catalog->registeredGrant('access.roles.delete'))->toBeFalse()
        ->and($catalog->registeredGrant('access.*'))->toBeFalse()
        ->and($catalog->registeredGrant('*'))->toBeFalse();
});
