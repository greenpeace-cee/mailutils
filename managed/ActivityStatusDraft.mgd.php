<?php

// Activity status of messages that have not been sent yet
// (see MailutilsMessage.send). supportcase used to create this status;
// "match" adopts an existing one.
return [
  [
    'name' => 'OptionValue_activity_status_Draft',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id.name' => 'activity_status',
        'name' => 'Draft',
        'label' => 'Draft email',
        'grouping' => 'Closed',
        'is_active' => TRUE,
      ],
      'match' => ['option_group_id', 'name'],
    ],
  ],
];
