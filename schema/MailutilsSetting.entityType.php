<?php
use CRM_Mailutils_ExtensionUtil as E;

return [
  'name' => 'MailutilsSetting',
  'table' => 'civicrm_mailutils_setting',
  'class' => 'CRM_Mailutils_DAO_MailutilsSetting',
  'getInfo' => fn() => [
    'title' => E::ts('Mailutils Setting'),
    'title_plural' => E::ts('Mailutils Settings'),
    'description' => E::ts('Extended settings for CiviCRM Mail Accounts (Mail Settings)'),
    'log' => TRUE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique MailutilsSetting ID'),
      'primary_key' => TRUE,
      'auto_increment' => TRUE,
    ],
    'mail_setting_id' => [
      'title' => E::ts('Mail Setting ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'EntityRef',
      'required' => TRUE,
      'description' => E::ts('FK to Mail Setting'),
      'entity_reference' => [
        'entity' => 'MailSettings',
        'key' => 'id',
        'on_delete' => 'CASCADE',
      ],
    ],
    'mailutils_template_id' => [
      'title' => E::ts('Mailutils Template ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'EntityRef',
      'description' => E::ts('Mailtuils Template for new messages'),
      'entity_reference' => [
        'entity' => 'MailutilsTemplate',
        'key' => 'id',
        'on_delete' => 'SET NULL',
      ],
    ],
    'smtp_server' => [
      'title' => E::ts('SMTP Server'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'description' => E::ts('SMTP Server'),
    ],
    'smtp_port' => [
      'title' => E::ts('SMTP Port'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Text',
      'description' => E::ts('SMTP Port'),
    ],
    'smtp_username' => [
      'title' => E::ts('SMTP Username'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'description' => E::ts('SMTP Username'),
    ],
    'smtp_password' => [
      'title' => E::ts('SMTP Password'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'description' => E::ts('SMTP Password'),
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
    'from_email_address_id' => [
      'title' => E::ts('From Email Address'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Select',
      'required' => TRUE,
      'description' => E::ts('From Email Address'),
      // the from_email_address option group was replaced by SiteEmailAddress
      // in CiviCRM 6.0, keeping the IDs
      'pseudoconstant' => [
        'table' => 'civicrm_site_email_address',
        'key_column' => 'id',
        'label_column' => 'display_name',
      ],
      'entity_reference' => [
        'entity' => 'SiteEmailAddress',
        'key' => 'id',
        'fk' => FALSE,
      ],
    ],
    'advanced_config' => [
      'title' => E::ts('Advanced Configuration (JSON)'),
      'sql_type' => 'text',
      'input_type' => 'Text',
      'description' => E::ts('Advanced Configuration Options as JSON'),
      'serialize' => constant('CRM_Core_DAO::SERIALIZE_JSON'),
    ],
  ],
];
