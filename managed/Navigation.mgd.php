<?php

use CRM_Mailutils_ExtensionUtil as E;

return [
  [
    'name' => 'Navigation_Mailutils',
    'entity' => 'Navigation',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'domain_id' => 'current_domain',
        'parent_id.name' => 'Mailings',
        'name' => 'Mailutils',
        'label' => E::ts('Mailutils'),
        'permission' => ['access mailutils'],
        'permission_operator' => 'OR',
        'has_separator' => 2,
        'is_active' => TRUE,
      ],
      'match' => ['domain_id', 'name'],
    ],
  ],
  [
    'name' => 'Navigation_Mailutils_Templates',
    'entity' => 'Navigation',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'domain_id' => 'current_domain',
        'parent_id.name' => 'Mailutils',
        'name' => 'Mailutils_Templates',
        'label' => E::ts('Templates'),
        'url' => 'civicrm/mailutils/template',
        'permission' => ['access mailutils'],
        'permission_operator' => 'OR',
        'is_active' => TRUE,
      ],
      'match' => ['domain_id', 'name'],
    ],
  ],
];
