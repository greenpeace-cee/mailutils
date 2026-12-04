<?php

namespace Civi\Mailutils;

use Civi\Api4;
use Civi\Mailutils\Test\MailutilsTestCase;
use Civi\Test\FormTrait;
use Civi\Test\PageTrait;

/**
 * Test what installing mailutils provides: entities, schema, managed
 * entities, settings, permissions, menu items and the template admin UI
 *
 * These depend on civix/mixin infrastructure and are most likely to change
 * during civix upgrades.
 *
 * Set MAILUTILS_UPDATE_SCHEMA_SNAPSHOT=1 to rewrite the schema snapshot after
 * an intended schema change.
 *
 * @group headless
 */
class InstallTest extends MailutilsTestCase {

  use FormTrait;
  use PageTrait;

  const SCHEMA_SNAPSHOT = __DIR__ . '/../../../fixtures/schema.json';

  const ENTITIES = [
    'MailutilsThread' => 'civicrm_mailutils_thread',
    'MailutilsTemplate' => 'civicrm_mailutils_template',
    'MailutilsSetting' => 'civicrm_mailutils_setting',
    'MailutilsMessage' => 'civicrm_mailutils_message',
    'MailutilsMessageParty' => 'civicrm_mailutils_message_party',
  ];

  /**
   * Compare the installed schema with the snapshot
   */
  public function testSchema(): void {
    $schema = $this->getSchema();
    if (getenv('MAILUTILS_UPDATE_SCHEMA_SNAPSHOT')) {
      file_put_contents(self::SCHEMA_SNAPSHOT, json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }
    $this->assertEquals(json_decode(file_get_contents(self::SCHEMA_SNAPSHOT), TRUE), $schema);
  }

  private function getSchema(): array {
    $schema = [];
    $tables = "'" . implode("','", self::ENTITIES) . "'";
    $columns = \CRM_Core_DAO::executeQuery("
      SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT
      FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$tables})
      ORDER BY TABLE_NAME, ORDINAL_POSITION");
    while ($columns->fetch()) {
      $schema[$columns->TABLE_NAME]['columns'][$columns->COLUMN_NAME] = [
        // normalize MariaDB/MySQL differences: integer display width, NULL default
        'type' => preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $columns->COLUMN_TYPE),
        'nullable' => $columns->IS_NULLABLE === 'YES',
        'default' => $columns->COLUMN_DEFAULT === 'NULL' ? NULL : $columns->COLUMN_DEFAULT,
        'extra' => $columns->EXTRA,
        'comment' => $columns->COLUMN_COMMENT,
      ];
    }
    $indexes = \CRM_Core_DAO::executeQuery("
      SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS COLUMNS
      FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$tables})
      GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
      ORDER BY TABLE_NAME, INDEX_NAME");
    while ($indexes->fetch()) {
      // index names are generated and may differ between installs, key by columns
      $schema[$indexes->TABLE_NAME]['indexes'][$indexes->COLUMNS] = [
        'unique' => !$indexes->NON_UNIQUE,
        'primary' => $indexes->INDEX_NAME === 'PRIMARY',
      ];
    }
    $foreignKeys = \CRM_Core_DAO::executeQuery("
      SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE
      FROM information_schema.KEY_COLUMN_USAGE k
      JOIN information_schema.REFERENTIAL_CONSTRAINTS r
        ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
      WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME IN ({$tables})
      ORDER BY k.TABLE_NAME, k.COLUMN_NAME");
    while ($foreignKeys->fetch()) {
      // constraint names are generated and may change, key by column
      $schema[$foreignKeys->TABLE_NAME]['foreign_keys'][$foreignKeys->COLUMN_NAME] = [
        'references' => "{$foreignKeys->REFERENCED_TABLE_NAME}.{$foreignKeys->REFERENCED_COLUMN_NAME}",
        'on_delete' => $foreignKeys->DELETE_RULE,
      ];
    }
    ksort($schema);
    return $schema;
  }

  /**
   * Option groups and values used for pseudoconstants (mgd-php mixin)
   */
  public function testManagedOptionValues(): void {
    $this->assertEquals(
      ['from' => 1, 'to' => 2, 'cc' => 3, 'bcc' => 4],
      array_map('intval', Api4\OptionValue::get(FALSE)
        ->addWhere('option_group_id:name', '=', 'mailutils_party_type')
        ->execute()
        ->column('value', 'name'))
    );
    $this->assertEquals(
      'Draft email',
      Api4\OptionValue::get(FALSE)
        ->addWhere('option_group_id:name', '=', 'activity_status')
        ->addWhere('name', '=', 'Draft')
        ->execute()
        ->single()['label']
    );
    $this->assertEquals(
      ['headers_and_footers' => 1],
      array_map('intval', Api4\OptionValue::get(FALSE)
        ->addWhere('option_group_id:name', '=', 'mailutils_template_category')
        ->execute()
        ->column('value', 'name'))
    );
  }

  /**
   * MailutilsSetting.from_email_address_id refers to a site "From" address.
   * Core 6.0 replaced the from_email_address option group with the
   * SiteEmailAddress entity.
   */
  public function testFromEmailAddressOptions(): void {
    $options = Api4\MailutilsSetting::getFields(FALSE)
      ->setLoadOptions(TRUE)
      ->addWhere('name', '=', 'from_email_address_id')
      ->execute()
      ->single()['options'];
    $siteEmailAddressIds = Api4\SiteEmailAddress::get(FALSE)
      ->addWhere('domain_id', '=', 'current_domain')
      ->execute()
      ->column('id');
    $this->assertNotEmpty($siteEmailAddressIds);
    $this->assertEqualsCanonicalizing($siteEmailAddressIds, array_keys($options ?: []));
  }

  /**
   * Settings (setting-php mixin)
   */
  public function testSettings(): void {
    $settings = Api4\Setting::getFields(FALSE)
      ->addWhere('name', 'LIKE', 'mailutils_%')
      ->execute()
      ->indexBy('name');
    $this->assertEqualsCanonicalizing(['mailutils_case_assignment_email_blacklist', 'mailutils_default_location_type_id'], array_keys($settings->getArrayCopy()));
    $this->assertSame([], \Civi::settings()->get('mailutils_case_assignment_email_blacklist'));
    $this->assertSame([], Api4\Setting::get(FALSE)
      ->addSelect('mailutils_case_assignment_email_blacklist')
      ->execute()
      ->first()['value']);
    $this->assertNull(\Civi::settings()->get('mailutils_default_location_type_id'));
  }

  /**
   * Permission, menu routes (menu-xml mixin) and navigation
   */
  public function testMenuAndNavigation(): void {
    $this->assertCount(1, Api4\Permission::get(FALSE)->addWhere('name', '=', 'access mailutils')->execute());
    foreach (['civicrm/mailutils/template' => 'CRM_Mailutils_Page_MailutilsTemplates', 'civicrm/mailutils/template/add' => 'CRM_Mailutils_Form_MailutilsTemplate'] as $path => $class) {
      $item = \CRM_Core_Menu::get($path);
      $this->assertEquals($class, is_array($item['page_callback']) ? $item['page_callback'][0] : $item['page_callback']);
      $this->assertEquals([['access mailutils'], 'and'], $item['access_arguments']);
    }

    $navigation = Api4\Navigation::get(FALSE)
      ->addSelect('name', 'url', 'permission', 'parent_id.name')
      ->addWhere('name', 'IN', ['Mailutils', 'Mailutils_Templates'])
      ->addWhere('domain_id', '=', 'current_domain')
      ->execute()
      ->indexBy('name');
    $this->assertEquals('Mailings', $navigation['Mailutils']['parent_id.name']);
    $this->assertEquals('Mailutils', $navigation['Mailutils_Templates']['parent_id.name']);
    $this->assertEquals('civicrm/mailutils/template', $navigation['Mailutils_Templates']['url']);
    $this->assertEquals(['access mailutils'], $navigation['Mailutils_Templates']['permission']);
  }

  /**
   * The template form loads options for support_case_category_id from an
   * option group created by supportcase
   */
  public function testTemplateAdminUi(): void {
    $this->requireExtension('supportcase');
    $headersCategory = \CRM_Core_PseudoConstant::getKey('CRM_Mailutils_BAO_MailutilsTemplate', 'template_category_id', 'headers_and_footers');
    $start = \CRM_Mailutils_Utils_MessageHandler::START_SMARTY_ESCAPE_WORD;
    $end = \CRM_Mailutils_Utils_MessageHandler::END_SMARTY_ESCAPE_WORD;

    // create
    $form = $this->getTestForm('CRM_Mailutils_Form_MailutilsTemplate', [
      'name' => 'Signature',
      'template_category_id' => $headersCategory,
      'support_case_category_id' => '',
      'message' => "<p>Regards {$start}{if \$a &gt; 1}x{/if}{$end}</p>",
    ])->processForm();
    $this->assertEmpty($form->getValidationOutput());
    $template = Api4\MailutilsTemplate::get(FALSE)
      ->addWhere('name', '=', 'Signature')
      ->execute()
      ->single();
    $this->assertEquals("<p>Regards {$start}{if \$a > 1}x{/if}{$end}</p>", $template['message']);
    $this->assertEquals($headersCategory, $template['template_category_id']);

    // update
    $this->getTestForm('CRM_Mailutils_Form_MailutilsTemplate', [
      'id' => $template['id'],
      'name' => 'Signature v2',
      'template_category_id' => $headersCategory,
      'message' => '<p>Bye</p>',
    ], ['id' => $template['id']])->processForm();
    $updated = Api4\MailutilsTemplate::get(FALSE)
      ->addWhere('id', '=', $template['id'])
      ->execute()
      ->single();
    $this->assertEquals('Signature v2', $updated['name']);
    $this->assertEquals('<p>Bye</p>', $updated['message']);

    // list
    $page = $this->getTestPage('CRM_Mailutils_Page_MailutilsTemplates');
    $page->run();
    $this->assertStringContainsString('Signature v2', $page->getOutput());
    $this->assertStringContainsString('Headers/Footers', $page->getOutput());
  }

}
