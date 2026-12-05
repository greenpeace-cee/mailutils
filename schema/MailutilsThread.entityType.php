<?php
use CRM_Mailutils_ExtensionUtil as E;

return [
  'name' => 'MailutilsThread',
  'table' => 'civicrm_mailutils_thread',
  'class' => 'CRM_Mailutils_DAO_MailutilsThread',
  'getInfo' => fn() => [
    'title' => E::ts('Mailutils Thread'),
    'title_plural' => E::ts('Mailutils Threads'),
    'description' => E::ts('CiviCRM mailutils thread container'),
    'log' => TRUE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique MailutilsThread ID'),
      'primary_key' => TRUE,
      'auto_increment' => TRUE,
    ],
  ],
];
