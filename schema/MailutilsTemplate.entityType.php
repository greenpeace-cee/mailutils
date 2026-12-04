<?php
use CRM_Mailutils_ExtensionUtil as E;

return [
  'name' => 'MailutilsTemplate',
  'table' => 'civicrm_mailutils_template',
  'class' => 'CRM_Mailutils_DAO_MailutilsTemplate',
  'getInfo' => fn() => [
    'title' => E::ts('Mailutils Template'),
    'title_plural' => E::ts('Mailutils Templates'),
    'description' => E::ts('Mailutils message templates'),
    'log' => TRUE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique MailutilsTemplate ID'),
      'primary_key' => TRUE,
      'auto_increment' => TRUE,
    ],
    'name' => [
      'title' => E::ts('Name'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Name'),
    ],
    'template_category_id' => [
      'title' => E::ts('Template Category'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Select',
      'required' => TRUE,
      'description' => E::ts('Template Category'),
      'pseudoconstant' => [
        'option_group_name' => 'mailutils_template_category',
      ],
    ],
    'support_case_category_id' => [
      'title' => E::ts('Support Case Category'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Select',
      'description' => E::ts('Support Case Category'),
      'pseudoconstant' => [
        'option_group_name' => 'support_case_category',
      ],
    ],
    'message' => [
      'title' => E::ts('Message'),
      'sql_type' => 'text',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Message'),
    ],
  ],
];
