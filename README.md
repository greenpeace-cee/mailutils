# mailutils

[![Run unit tests](https://github.com/greenpeace-cee/mailutils/actions/workflows/unit-tests.yml/badge.svg)](https://github.com/greenpeace-cee/mailutils/actions/workflows/unit-tests.yml)

mailutils provides a framework for email clients in CiviCRM. It is typically
used in combination with other extensions like [supportcase](https://github.com/greenpeace-cee/supportcase).

The extension is licensed under [AGPL-3.0](LICENSE.txt).

## Requirements

* PHP 8.5+
* CiviCRM 6.21+ with CiviCase enabled
* [at.greenpeace.casetools](https://github.com/greenpeace-cee/at.greenpeace.casetools)

For older CiviCRM versions, use the `1.4` branch.

Optional integrations:

* [supportcase](https://github.com/greenpeace-cee/supportcase): files inbound
  emails as support cases (see `support_case_category_id` below) and provides
  the UI for replying to them
* [SQL Tasks](https://github.com/systopia/de.systopia.sqltasks): post-processing
  of inbound emails (see `advanced_config` below)
* [Fast Activity](https://github.com/systopia/de.systopia.fastactivity): emails
  are shown in its activity view

## Installation (Web UI)

This extension has not yet been published for installation via the web UI.

## Installation (CLI, Zip)

Sysadmins and developers may download the `.zip` file for this extension and
install it with the command-line tool [cv](https://github.com/civicrm/cv).

```bash
cd <extension-dir>
cv dl mailutils@https://github.com/greenpeace-cee/mailutils/archive/master.zip
```

## Installation (CLI, Git)

Sysadmins and developers may clone the [Git](https://en.wikipedia.org/wiki/Git) repo for this extension and
install it with the command-line tool [cv](https://github.com/civicrm/cv).

```bash
git clone https://github.com/greenpeace-cee/mailutils.git
cv en mailutils
```

## Configuration

Mailutils expands the "Mail Accounts" feature in CiviCRM. To get started, first
set up a **IMAP** mail account with Email-to-Activity processing. Refer
to the [relevant section of the CiviCRM System Administrator Guide](https://docs.civicrm.org/sysadmin/en/latest/setup/civimail/inbound/#autofiling-email-activities-via-emailprocessor)
for details. Make sure to keep "Skip emails which do not have a Case ID or Case hash"
and "Do not create new contacts when filing emails" unchecked.

After configuring the Mail Account in CiviCRM, you need to perform some additional
configuration in `mailutils` so the extension knows how to process and send
emails for this account. There is no UI for this at the moment, but you can
use API4 to create the setting record. Using the command-line, your configuration
may look like this:

```bash
cv api4 MailutilsSetting.create +v mail_setting_id=1 +v support_case_category_id:name=without_category +v from_email_address_id=1 +v smtp_server=example.com +v smtp_port=465 +v smtp_username=user@example.com +v smtp_password=secret
```

* `mail_setting_id`: This is the ID of the mail account you configured in the previous step.
  If you want to configure multiple mail accounts, you'll need to repeat this step with each ID.
* `support_case_category_id:name`: If you want to use this extension with the `supportcase`
  extension, setting this value causes inbound emails to be processed as Support Cases and filed
  under the provided Support Case Category. Custom categories can be created via the corresponding
  Option Group. Support Case Categories can be used in various ways depending on how you organize
  your public email addresses - for example, you may have separate categories (and email addresses)
  for donor support and press requests.
* `from_email_address_id`: ID of the site email address (sender name and address) used when
  sending emails from this inbox. Site email addresses are managed via
  Administer > Communications > Site From Email Addresses.
* `smtp_server`, `smtp_username` and `smtp_password`: This SMTP server will be used to send emails.
  TLS support is currently required for all connections (not StartTLS).
* `mailutils_template_id`: ID of the default template that should be used when composing emails
  in this inbox. Templates can be managed via Mailings > Mailutils > Templates.
* `advanced_config`: Optional JSON with additional processing of inbound emails:
  * `case_type`: name of a case type. If the contacts involved in an email (sender, recipients and
    email addresses in the subject, except blacklisted addresses) have exactly one case of this type
    (any status, not deleted), the email is filed on that case and the case client becomes the
    activity target.
  * `postprocessor.sqltasks`: list of SQL Task IDs that are run (asynchronously) for every inbound
    email. The tasks receive the activity ID, support case category ID and case ID as JSON input.

  For example: `+v 'advanced_config={"case_type":"vip","postprocessor":{"sqltasks":[12]}}'`

### Polling

`cv api3 MailutilsMessage.poll interval=30` fetches inbound emails continuously
(every 30 seconds by default) instead of relying on the scheduled job. Use
`max_iterations` to stop after a number of iterations.

### Settings

#### `mailutils_default_location_type_id`

To alter the default location type mailutils uses when adding *new* email
addresses, you can change the `mailutils_default_location_type_id` setting.
This is useful if you want to use a dedicated location type for support-only
addresses which you may not want (or be allowed) to use for other purposes.
If no value is set, the global default location type will be used.

#### `mailutils_case_assignment_email_blacklist`

List of email addresses that are ignored when assigning emails to cases via
`advanced_config.case_type`, e.g. your own addresses. `*` can be used as
wildcard, e.g. `["*@example.org"]`.

## Usage

This extension provides a framework that can be used by other extensions. Users
will mostly interact with extensions like `supportcase` that use this framework.

## Development

Tests are headless PHPUnit tests and require a buildkit/civibuild environment:

```bash
CIVICRM_UF=UnitTests phpunit9
```

Tests for optional integrations are skipped if the respective extension is not
available. To run without them even if they are, set
`MAILUTILS_TEST_WITHOUT_OPTIONAL_EXTENSIONS=1`.

The test database is reused between runs. After changing managed entities,
settings or the schema, force a reinstall once (e.g. temporarily use
`->apply(TRUE)` in `MailutilsTestCase::setUpHeadless()`).
