<?php

return [
  [
    'module' => 'mailutils',
    'name' => 'mailutils_template_category',
    'entity' => 'OptionGroup',
    'cleanup' => 'never',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'mailutils_template_category',
        'title' => 'Mailutils Template Category',
        'data_type' => 'Integer',
        'is_active' => TRUE,
      ],
      'match' => ['name'],
    ],
  ],
  [
    'module' => 'mailutils',
    'name' => 'mailutils_template_category_headers_footers',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id.name' => 'mailutils_template_category',
        'value' => 1,
        'name' => 'headers_and_footers',
        'label' => 'Headers/Footers',
        'is_active' => TRUE,
      ],
      'match' => ['option_group_id', 'name'],
    ],
  ],
];
