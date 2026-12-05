<?php
use CRM_Mailutils_ExtensionUtil as E;

return [
  'name' => 'MailutilsMessageParty',
  'table' => 'civicrm_mailutils_message_party',
  'class' => 'CRM_Mailutils_DAO_MailutilsMessageParty',
  'getInfo' => fn() => [
    'title' => E::ts('Mailutils Message Party'),
    'title_plural' => E::ts('Mailutils Message Parties'),
    'description' => E::ts('CiviCRM mailutils message parties'),
    'log' => TRUE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique MailutilsMessageParty ID'),
      'primary_key' => TRUE,
      'auto_increment' => TRUE,
    ],
    'mailutils_message_id' => [
      'title' => E::ts('Mailutils Message ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'EntityRef',
      'description' => E::ts('FK to Mailutils Message'),
      'entity_reference' => [
        'entity' => 'MailutilsMessage',
        'key' => 'id',
        'on_delete' => 'CASCADE',
      ],
    ],
    'contact_id' => [
      'title' => E::ts('Contact ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'EntityRef',
      'description' => E::ts('FK to Contact'),
      'entity_reference' => [
        'entity' => 'Contact',
        'key' => 'id',
        'on_delete' => 'SET NULL',
      ],
    ],
    'party_type_id' => [
      'title' => E::ts('Party Type'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Select',
      'required' => TRUE,
      'description' => E::ts('Message Party Type (From, To, CC, BCC)'),
      'pseudoconstant' => [
        'option_group_name' => 'mailutils_party_type',
      ],
    ],
    'name' => [
      'title' => E::ts('Party Name'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'description' => E::ts('Party name'),
    ],
    'email' => [
      'title' => E::ts('Party Email'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Party email'),
    ],
  ],
];
