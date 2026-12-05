<?php

return [
  [
    'module' => 'mailutils',
    'name' => 'mailutils_party_type',
    'entity' => 'OptionGroup',
    'cleanup' => 'never',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'mailutils_party_type',
        'title' => 'Mailutils Party Type',
        'data_type' => 'Integer',
        'is_active' => TRUE,
      ],
      'match' => ['name'],
    ],
  ],
  [
    'module' => 'mailutils',
    'name' => 'mailutils_party_type_from',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id.name' => 'mailutils_party_type',
        'value' => 1,
        'name' => 'from',
        'label' => 'From',
        'is_active' => TRUE,
      ],
      'match' => ['option_group_id', 'name'],
    ],
  ],
  [
    'module' => 'mailutils',
    'name' => 'mailutils_party_type_to',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id.name' => 'mailutils_party_type',
        'value' => 2,
        'name' => 'to',
        'label' => 'To',
        'is_active' => TRUE,
      ],
      'match' => ['option_group_id', 'name'],
    ],
  ],
  [
    'module' => 'mailutils',
    'name' => 'mailutils_party_type_cc',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id.name' => 'mailutils_party_type',
        'value' => 3,
        'name' => 'cc',
        'label' => 'CC',
        'is_active' => TRUE,
      ],
      'match' => ['option_group_id', 'name'],
    ],
  ],
  [
    'module' => 'mailutils',
    'name' => 'mailutils_party_type_bcc',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id.name' => 'mailutils_party_type',
        'value' => 4,
        'name' => 'bcc',
        'label' => 'BCC',
        'is_active' => TRUE,
      ],
      'match' => ['option_group_id', 'name'],
    ],
  ],
];
