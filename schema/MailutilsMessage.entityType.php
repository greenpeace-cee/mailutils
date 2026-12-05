<?php
use CRM_Mailutils_ExtensionUtil as E;

return [
  'name' => 'MailutilsMessage',
  'table' => 'civicrm_mailutils_message',
  'class' => 'CRM_Mailutils_DAO_MailutilsMessage',
  'getInfo' => fn() => [
    'title' => E::ts('Mailutils Message'),
    'title_plural' => E::ts('Mailutils Messages'),
    'description' => E::ts('CiviCRM mailutils message container'),
    'log' => TRUE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique MailutilsMessage ID'),
      'primary_key' => TRUE,
      'auto_increment' => TRUE,
    ],
    'activity_id' => [
      'title' => E::ts('Activity ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'EntityRef',
      'required' => TRUE,
      'description' => E::ts('FK to Activity'),
      'entity_reference' => [
        'entity' => 'Activity',
        'key' => 'id',
        'on_delete' => 'CASCADE',
      ],
    ],
    'mail_setting_id' => [
      'title' => E::ts('Mail Setting ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'EntityRef',
      'description' => E::ts('FK to Mail Setting'),
      'entity_reference' => [
        'entity' => 'MailSettings',
        'key' => 'id',
        'on_delete' => 'SET NULL',
      ],
    ],
    'mailutils_thread_id' => [
      'title' => E::ts('Mailutils Thread ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'EntityRef',
      'description' => E::ts('FK to Mailutils Thread'),
      'entity_reference' => [
        'entity' => 'MailutilsThread',
        'key' => 'id',
        'on_delete' => 'SET NULL',
      ],
    ],
    'subject' => [
      'title' => E::ts('Subject'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'description' => E::ts('Subject'),
    ],
    'subject_normalized' => [
      'title' => E::ts('Subject (Normalized)'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'description' => E::ts('Normalized Subject'),
    ],
    'message_id' => [
      'title' => E::ts('Message ID'),
      'sql_type' => 'varchar(995)',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Message ID'),
    ],
    'in_reply_to' => [
      'title' => E::ts('In Reply To'),
      'sql_type' => 'varchar(995)',
      'input_type' => 'Text',
      'description' => E::ts('Message ID this message is in reply to'),
    ],
    'headers' => [
      'title' => E::ts('Headers'),
      'sql_type' => 'longtext',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Mail Envelope headers (JSON)'),
    ],
    'body' => [
      'title' => E::ts('Body'),
      'sql_type' => 'longtext',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Mail content (JSON)'),
    ],
  ],
];
