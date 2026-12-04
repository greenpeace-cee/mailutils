<?php
namespace Civi\Api4;

/**
 * MailutilsEmailActivity entity.
 *
 * Provided by the Mail Utilities extension.
 *
 * @package Civi\Api4
 */
class MailutilsEmailActivity extends Generic\AbstractEntity {

  public static function getFields($check_permissions = TRUE) {
    return (new Generic\BasicGetFieldsAction(static::getEntityName(), __FUNCTION__, function($action) {
      return [
        [
          'name' => 'id',
          'data_type' => 'Integer',
          'description' => 'Unique identifier of the activity',
        ],
        [
          'name' => 'from',
          'data_type' => 'String',
          'description' => 'Name/address of the email sender',
        ],
        [
          'name' => 'to',
          'data_type' => 'String',
          'description' => 'Name/address of the email recipient',
        ],
        [
          'name' => 'date',
          'data_type' => 'String',
          'description' => 'Date of the email',
        ],
        [
          'name' => 'cc',
          'data_type' => 'Array',
          'description' => 'CC (Carbon Copy) of the email',
        ],
        [
          'name' => 'bcc',
          'data_type' => 'Array',
          'description' => 'BCC (Blind Carbon Copy) of the email',
        ],
        [
          'name' => 'subject',
          'data_type' => 'String',
          'description' => 'Subject of the email',
        ],
        [
          'name' => 'body',
          'data_type' => 'String',
          'description' => 'Email message body',
        ],
      ];
    }))->setCheckPermissions($check_permissions);
  }

  public static function get($check_permissions = TRUE) {
    return (new Generic\BasicGetAction(__CLASS__, __FUNCTION__, function($action) use ($check_permissions) {
      $query = Activity::get($check_permissions)
        ->addSelect('id', 'activity_date_time', 'message.id', 'message.subject', 'message.body')
        ->addJoin('MailutilsMessage AS message', 'INNER', ['message.activity_id', '=', 'id']);
      // narrow down the query; BasicGetAction applies all filters to the result
      foreach ($action->getWhere() as $filter) {
        if ($filter[0] === 'id') {
          $query->addWhere('id', $filter[1], $filter[2]);
        }
      }
      if ($action->getLimit()) {
        $query->setLimit($action->getLimit());
      }
      $activities = (array) $query->execute();
      if (!$activities) {
        return [];
      }

      $parties = MailutilsMessageParty::get(FALSE)
        ->addSelect('mailutils_message_id', 'party_type_id:name', 'name', 'email')
        ->addWhere('mailutils_message_id', 'IN', array_column($activities, 'message.id'))
        ->addOrderBy('id')
        ->execute();
      $addresses = [];
      foreach ($parties as $party) {
        $address = empty($party['name']) ? $party['email'] : "{$party['name']} <{$party['email']}>";
        $addresses[$party['mailutils_message_id']][$party['party_type_id:name']][] = $address;
      }

      $emails = [];
      foreach ($activities as $activity) {
        $messageAddresses = $addresses[$activity['message.id']] ?? [];
        $emails[] = [
          'id' => $activity['id'],
          'from' => implode(', ', $messageAddresses['from'] ?? []),
          'to' => implode(', ', $messageAddresses['to'] ?? []),
          'cc' => $messageAddresses['cc'] ?? [],
          'bcc' => $messageAddresses['bcc'] ?? [],
          'subject' => $activity['message.subject'],
          'date' => $activity['activity_date_time'],
          'body' => json_decode($activity['message.body'], TRUE)[0]['text'] ?? '',
        ];
      }
      return $emails;
    }))->setCheckPermissions($check_permissions);
  }

  public static function permissions() {
    return [
      'meta' => ['administer CiviCRM'],
      'default' => ['administer CiviCRM'],
      'get' => ['access CiviCRM'],
    ];
  }
}
