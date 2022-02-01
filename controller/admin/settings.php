<?php
/**
 * Admin Page: Settings
 */

namespace FDSUS\Controller\Admin;

use WP_Roles;
use FDSUS\Controller\Migrate;
use FDSUS\Controller\Admin\MetaBox as AdminMetaBoxController;
use FDSUS\Id;
use FDSUS\Model\Data;
use FDSUS\Model\Settings as SettingsModel;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\SheetCollection as SheetCollectionModel;
use FDSUS\Model\DbUpdate;
use Datetime;
use DateTimeZone;

class Settings
{
    private $data;

    public function __construct()
    {
        $this->data = new Data();
        add_action('admin_menu', array(&$this, 'menu'));

        if (
            isset($_POST['mode'])
            && $_POST['mode'] == 'submitted'
            && isset($_POST['return_path'])
            && $_POST['return_path'] == 'true'
        ) {
            add_action('phpmailer_init', array($this, 'fixReturnPath'));
        }
    }

    /**
     * Menu
     */
    public function menu()
    {
        add_submenu_page(
            'edit.php?post_type=' . SheetModel::POST_TYPE,
            __('Sign-up Sheets Settings', 'fdsus'),
            __('Settings', 'fdsus'),
            'manage_options',
            Id::PREFIX . '-settings',
            array(&$this, 'page')
        );
    }

    /**
     * Get options array
     *
     * $options = array(
     *     'id'      => 'sheet',
     *     'title'   => __('Sign-up Sheet', 'fdsus'),
     *     'order'   => 10,
     *     'options' => array(
     *         'label'    => 'Display Label',
     *         'name'     => 'field_name',
     *         'type'     => 'text', // Field type
     *         'note'     => 'Optional note',
     *         'options'  => array(), // optional array for select and multi-checbox/radio type fields
     *         'order'    => 10, // sort order
     *         'pro'      => false, // pro feature
     *         'class'    => 'some-class', // adds class to surrounding <tr> element
     *         'disabled' => false, // mark input field as disabled
     *    )
     * );
     *
     * @return array
     * @throws \Exception
     */
    public function getMetaBoxesData()
    {
        /** @global WP_Roles $wp_roles */
        global $wp_roles;
        $roles = $wp_roles->get_names();
        unset($roles['administrator']);
        unset($roles['signup_sheet_manager']);

        // Sheets Listing
        $sheetSelection = array('' => __('All', 'fdsus'));
        if (Id::isPro()) {
            $sheetCollection = new SheetCollectionModel();
            $sheets = $sheetCollection->get();
            foreach ($sheets as $sheet) {
                $sheetSelection[$sheet->ID] = '#' . ($sheet->ID) . ': ' . esc_html($sheet->post_title)
                    . (!empty($sheet->dlssus_date)
                        ? ' (' . date(get_option('date_format'), strtotime($sheet->dlssus_date)) . ')'
                        : null);
            }
        }

        // Custom field types
        $fieldTypesTask = array(
            'text'       => 'text',
            'textarea'   => 'textarea',
            'checkboxes' => 'checkboxes',
            'radio'      => 'radio',
            'dropdown'   => 'dropdown'
        );
        $fieldTypesSignup = $fieldTypesTask;
        $fieldTypesSignup['date'] = 'date';

        $options['sheet'] = array(
            'id'      => 'sheet',
            'title'   => __('Sign-up Sheet', 'fdsus'),
            'order'   => 10,
            'options' => array(
                array(
                    'label'   => __('Sheet order on Front-end', 'fdsus'),
                    'name'    => 'dls_sus_sheet_order',
                    'type'    => 'dropdown',
                    'options' => array('date', 'sheet id'),
                    'order'   => 10
                ),
                array(
                    'label' => __('Show All Sign-up Data Fields on Front-end', 'fdsus'),
                    'name'  => 'dls_sus_display_all',
                    'type'  => 'checkbox',
                    'note'  => __('WARNING: Sign-up sheet table will appear much like the table when sign-ups are viewed via the admin. This option will potentially display personal user information on the frontend like email address and phone.  This option is best used if you are using the [sign_up_sheet] short code within a password protected area. (This also overrides the "Front-end Display Names" option and displays all as full names.)', 'fdsus'),
                    'order' => 20
                ),
                array(
                    'label'   => __('Front-end Display Names', 'fdsus'),
                    'name'    => 'dls_sus_display_name',
                    'type'    => 'dropdown',
                    'note'    => __('How the user\'s name should be displayed on the front-end after they sign-up', 'fdsus'),
                    'options' => array(
                        'default'   => '"John S." - first name plus first letter of last name',
                        'full'      => '"John Smith" - full name',
                        'anonymous' => '"' . __('Filled', 'fdsus') . '" - ' . __('anonymous', 'fdsus'),
                    ),
                    'order'   => 30,
                    'pro'     => true
                ),
                array(
                    'label' => __('Show All Sheets in Compact Sign-up Mode', 'fdsus'),
                    'name'  => 'dls_sus_compact_signups',
                    'type'  => 'checkbox',
                    'note'  => __('Show sign-up spots on one line with just # of open spots and a link to sign-up if open.', 'fdsus'),
                    'order' => 40,
                    'pro'   => true
                ),
                array(
                    'label' => __('Enable task sign-up limit', 'fdsus'),
                    'name'  => 'dls_sus_task_signup_limit',
                    'type'  => 'checkbox',
                    'note'  => __('Prevent users from being able to sign-up for a task more than once.  This is checked by email address.', 'fdsus'),
                    'order' => 50,
                    'pro'   => true
                ),
                array(
                    'label' => __('Enable contiguous task sign-up limit', 'fdsus'),
                    'name'  => 'dls_sus_contiguous_task_signup_limit',
                    'type'  => 'checkbox',
                    'note'  => __('Prevent users from being able to sign-up for a task directly before or after a task for which they have already signed up.  This is checked by email address.', 'fdsus'),
                    'order' => 60,
                    'pro'   => true
                ),
                array(
                    'label' => __('Enable Task Checkboxes', 'fdsus'),
                    'name'  => 'dls_sus_enable_task_checkbox',
                    'type'  => 'checkbox',
                    'note'  => __('Allow check boxes on signup line items that allow user to sign up for multiple tasks.', 'fdsus'),
                    'order' => 70,
                    'pro'   => true
                ),
                array(
                    'label' => __('Enable Spot Lock', 'fdsus'),
                    'name'  => 'dls_sus_spot_lock',
                    'type'  => 'checkbox',
                    'note'  => __('Spot will be locked and held for current user for 3 minutes when they access the sign-up form page.  Spot Lock is available when signing up for a single task at a time.', 'fdsus'),
                    'order' => 80,
                    'pro'   => true
                ),
                array(
                    'label' => __('Hide self-removal from Sign-up Sheet', 'fdsus'),
                    'name'  => 'dls_sus_hide_removal',
                    'type'  => 'checkbox',
                    'note' => __('Hides the "Remove" link from the sign-up form if users were logged in when they signed up. This is always hidden if "Front-end Display Names" is set to "anonymous".', 'fdsus'),
                    'order' => 85,
                    'pro'   => true
                ),
                array(
                    'label' => __('Show Filled Spots in Admin Edit Sheet', 'fdsus'),
                    'name'  => 'dls_sus_show_filled_spots_admin_edit',
                    'type'  => 'checkbox',
                    'note'  => __('Show names and count of filled spots in the admin Edit Sheet screen.', 'fdsus'),
                    'order' => 90,
                    'pro'   => true
                ),
                array(
                    'label'   => __('Custom Task Fields', 'fdsus'),
                    'name'    => 'dls_sus_custom_task_fields',
                    'type'    => 'repeater',
                    'note'    => 'To add more fields, save this page and a new blank row will appear.<br />* Options are for checkbox, radio and dropdown fields.  Put multiple values on new lines.<br /><br /><strong>NOTE: Custom Task Fields are for display only on the frontend. To add custom fields that your users fill out, use the Custom Sign-up Fields in the "Sign-up Form" section below.</strong>',
                    'options' => array(
                        array('label' => 'Name', 'name' => 'name', 'type' => 'text'),
                        array('label' => 'Slug', 'name' => 'slug', 'type' => 'text'),
                        array('label' => 'Type', 'name' => 'type', 'type' => 'dropdown', 'options' => $fieldTypesTask),
                        array('label' => 'Options', 'name' => 'options', 'type' => 'textarea', 'note' => '*'),
                        array('label' => 'Sheets', 'name' => 'sheet_ids', 'type' => 'multiselect', 'options' => $sheetSelection),
                    ),
                    'order'   => 100,
                    'pro'     => true
                )
            ),
        );

        $options['form'] = array(
            'id'      => 'form',
            'title'   => __('Sign-up Form', 'fdsus'),
            'order'   => 20,
            'options' => array(
                array(
                    'label' => __('Show "Remember Me" checkbox', 'fdsus'),
                    'name'  => 'dls_sus_remember',
                    'type'  => 'checkbox',
                    'order' => 5,
                    'pro'   => true
                ),
                array(
                    'label' => __('Set Phone as Optional', 'fdsus'),
                    'name'  => 'dls_sus_optional_phone',
                    'type'  => 'checkbox',
                    'order' => 10
                ),
                array(
                    'label' => __('Set Address as Optional', 'fdsus'),
                    'name' => 'dls_sus_optional_address',
                    'type' => 'checkbox',
                    'order' => 20
                ),
                array(
                    'label' => __('Hide Phone Field', 'fdsus'),
                    'name'  => 'dls_sus_hide_phone',
                    'type'  => 'checkbox',
                    'order' => 30
                ),
                array(
                    'label' => __('Hide Address Fields', 'fdsus'),
                    'name'  => 'dls_sus_hide_address',
                    'type'  => 'checkbox',
                    'order' => 40
                ),
                array(
                    'label' => __('Disable Mail Check Validation', 'fdsus'),
                    'name'  => 'dls_sus_deactivate_email_validation',
                    'type'  => 'checkbox',
                    'note'  => __('Validation includes a JS check for standard email formatting, possible incorrect domains with suggestions as well as an MX record check on the domain to confirm it is setup to receive emails', 'fdsus'),
                    'order' => 50
                ),
                array(
                    'label' => __('Sign-up Success Message Receipt', 'fdsus'),
                    'name'  => 'dls_sus_signup_receipt',
                    'type'  => 'checkbox',
                    'note'  => __('Displays a receipt below the sign-up success message which includes a copy of all the task details and all fields they entered in the sign-up form. Default: `unchecked`', 'fdsus'),
                    'order' => 60,
                    'pro'   => true
                ),
                array(
                    'label'   => __('Custom Sign-up Fields', 'fdsus'),
                    'name'    => 'dls_sus_custom_fields',
                    'type'    => 'repeater',
                    'note'    => 'To add more fields, save this page and a new blank row will appear.<br />* Options are for checkbox, radio and dropdown fields.  Put multiple values on new lines.',
                    'options' => array(
                        array('label' => 'Name', 'name' => 'name', 'type' => 'text'),
                        array('label' => 'Slug', 'name' => 'slug', 'type' => 'text'),
                        array('label' => 'Type', 'name' => 'type', 'type' => 'dropdown', 'options' => $fieldTypesSignup),
                        array('label' => 'Options', 'name' => 'options', 'type' => 'textarea', '*'),
                        array('label' => 'Sheets', 'name' => 'sheet_ids', 'type' => 'multiselect', 'options' => $sheetSelection),
                        array('label' => 'Required', 'name' => 'required', 'type' => 'checkbox'),
                        array('label' => 'Results on Frontend', 'name' => 'frontend_results', 'type' => 'checkbox'),
                    ),
                    'order'   => 70,
                    'pro'     => true
                ),
            )
        );

        $options['spam'] = array(
            'id'      => 'spam',
            'title'   => __('Captcha and Spam Prevention', 'fdsus'),
            'order'   => 30,
            'options' => array(
                array(
                    'label' => __('Disable honeypot', 'fdsus'),
                    'name'  => 'dls_sus_disable_honeypot',
                    'type'  => 'checkbox',
                    'note'  => __('A honeypot is a less-invasive technique to reduce SPAM submission using a hidden field on the sign-up form.  It can be used in place of or alongside the captcha.', 'fdsus')
                ),
                array(
                    'label' => __('Disable all Captcha', 'fdsus'),
                    'name'  => 'dls_sus_disable_captcha',
                    'type' => 'checkbox', __('Will disable all captcha even if you have reCAPTCHA enabled below', 'fdsus')),
                array('Use reCAPTCHA', 'dls_sus_recaptcha', 'checkbox', __('Will replace the default simple captcha validation', 'fdsus')),
                array('reCAPTCHA Public Key', 'dls_sus_recaptcha_public_key', 'text', __('From your account at www.recaptcha.com', 'fdsus')),
                array('reCAPTCHA Private Key', 'dls_sus_recaptcha_private_key', 'text', __('From your account at www.recaptcha.com', 'fdsus')),
                array('reCAPTCHA Version', 'dls_sus_recaptcha_version', 'dropdown', '', array('v2-checkbox' => 'v2 Checkbox', 'v2-invisible' => 'v2 Invisible')),
            )
        );

        $options['confirmation_email'] = array(
            'id'      => 'confirmation_email',
            'title'   => __('Confirmation E-mail', 'fdsus'),
            'order'   => 40,
            'options' => array(
                array(
                    'label' => __('Subject', 'fdsus'),
                    'name'  => 'dls_sus_email_subject',
                    'type'  => 'text',
                    /* translators: %s is replaced with the default subject */
                    'note'  => sprintf(__('If blank, defaults to... "%s"', 'fdsus'), SettingsModel::$defaultMailSubjects['signup']),
                    'order' => 10
                ),
                array(
                    'label' => __('From E-mail Address', 'fdsus'),
                    'name'  => 'dls_sus_email_from',
                    'type'  => 'text',
                    'note'  => __('If blank, defaults to WordPress email on file under Settings > General', 'fdsus'),
                    'order' => 20
                ),
                array(
                    'label'    => __('BCC', 'fdsus'),
                    'name'     => 'dls_sus_email_bcc',
                    'type'     => 'text',
                    'note'     => __('Comma separate for multiple email addresses', 'fdsus'),
                    'order'    => 30,
                    'pro'      => true
                ),
                array(
                    'label'    => __('Message', 'fdsus'),
                    'name'     => 'dls_sus_email_message',
                    'type'     => 'textarea',
                    'note'     => sprintf(
                        '%s<br>
                            <code>{signup_details}</code> - %s<br>
                            <code>{signup_firstname}</code> - %s<br>
                            <code>{signup_lastname}</code> - %s<br>
                            <code>{signup_email}</code> - %s<br>
                            <code>{site_name}</code> - %s<br>
                            <code>{site_url}</code> - %s<br>
                            <code>{removal_link}</code> - %s',
                        __('Variables that can be used in template...', 'fdsus'),
                        __('Multi-line list of sign-up details such as date, sheet title, task title', 'fdsus'),
                        __('First name of user that signed up', 'fdsus'),
                        __('Last name of user that signed up', 'fdsus'),
                        __('Email of user that signed up', 'fdsus'),
                        __('Name of site as defined in Settings > General > Site Title', 'fdsus'),
                        __('URL of site', 'fdsus'),
                        __('Link to remove sign-up', 'fdsus')
                    ),
                    'order'    => 40,
                    'pro'      => true
                )
            )
        );

        $options['removal_confirmation_email'] = array(
            'id'      => 'removal_confirmation_email',
            'title'   => __('Removal Confirmation E-mail', 'fdsus') . (!Id::isPro() ? ' <span class="dls-sus-pro" title="Pro Feature">Pro</span>' : ''),
            'order'   => 50,
            'options' => array(
                array(
                    'label' => __('Message', 'fdsus'),
                    'name'  => 'dls_sus_removed_email_message',
                    'type'  => 'textarea',
                    'note'  => sprintf(
                        '%s<br>
                            <code>{signup_details}</code> - %s<br>
                            <code>{signup_firstname}</code> - %s<br>
                            <code>{signup_lastname}</code> - %s<br>
                            <code>{signup_email}</code> - %s<br>
                            <code>{site_name}</code> - %s<br>
                            <code>{site_url}</code> - %s',
                        __('Variables that can be used in template...', 'fdsus'),
                        __('Multi-line list of sign-up details such as date, sheet title, task title', 'fdsus'),
                        __('First name of user that signed up', 'fdsus'),
                        __('Last name of user that signed up', 'fdsus'),
                        __('Email of user that signed up', 'fdsus'),
                        __('Name of site as defined in Settings > General > Site Title', 'fdsus'),
                        __('URL of site', 'fdsus')
                    ),
                    'pro' => true
                ),
            )
        );

        // Set next scheduled reminder check
        $reminderCheckUtcTimestamp = wp_next_scheduled('dls_sus_send_reminders');
        $displayReminderCheckTime = 'NOT SCHEDULED';
        if (!empty($reminderCheckUtcTimestamp)) {
            $timezoneString = get_option('timezone_string');
            if (empty($timezoneString)) {
                $reminderCheckUtcTimestamp = $reminderCheckUtcTimestamp + (get_option('gmt_offset', 0) * 60 * 60);
            }
            $reminderCheckDate = new DateTime(date('Y-m-d H:i:s', $reminderCheckUtcTimestamp), new DateTimeZone('UTC'));
            $timezoneString = get_option('timezone_string');
            if (!empty($timezoneString)) {
                $reminderCheckDate->setTimezone(new DateTimeZone($timezoneString));
            }
            $displayReminderCheckTime = $reminderCheckDate->format('M j, Y g:i a');
        }

        $options['reminder_email'] = array(
            'id'      => 'reminder_email',
            'title'   => __('Reminder E-mail', 'fdsus') . (!Id::isPro() ? ' <span class="dls-sus-pro" title="Pro Feature">Pro</span>' : ''),
            'order'   => 60,
            'options' => array(
                array(
                    'label' => __('Enable Reminders', 'fdsus'),
                    'name'  => 'dls_sus_reminder_email',
                    'type'  => 'checkbox',
                    'note'   => 'Next scheduled reminder check: ' . $displayReminderCheckTime . ' <br />* Your site will check hourly to see if there are reminders that need to be sent using the WordPress Cron.<br />* If you just enabled/disabled this, you may need to refresh this page to see the updated "Next scheduled reminder"',
                    'pro' => true
                ),
                array(
                    'label' => __('Reminder Schedule', 'fdsus'),
                    'name'  => 'dls_sus_reminder_email_days_before',
                    'type'  => 'text',
                    'note'  => __('Number of days before the date on the sign-up sheet that the email should be sent.  Use whole numbers, for example, to remind one day before use...', 'fdsus') . ' <code>1</code> ' . __('This field is required.', 'fdsus'),
                    'pro' => true
                ),
                array(
                    'label' => __('Subject', 'fdsus'),
                    'name'  => 'dls_sus_reminder_email_subject',
                    'type'  => 'text',
                    'note'  => 'If blank, defaults to... "' . SettingsModel::$defaultMailSubjects['reminder'] . '"',
                    'pro' => true
                ),
                array(
                    'label' => __('From E-mail Address', 'fdsus'),
                    'name'  => 'dls_sus_reminder_email_from',
                    'type'  => 'text',
                    'note'  => __('If blank, defaults to WordPress email on file under Settings > General', 'fdsus'),
                    'pro' => true
                ),
                array(
                    'label' => __('BCC', 'fdsus'),
                    'name'  => 'dls_sus_reminder_email_bcc',
                    'type'  => 'text',
                    'note'  => __('Comma separate for multiple email addresses', 'fdsus'),
                    'pro' => true
                ),
                array(
                    'label' => __('Message', 'fdsus'),
                    'name'  => 'dls_sus_reminder_email_message',
                    'type'  => 'textarea',
                    'note'  => sprintf(
                        '%s<br>
                            <code>{signup_details}</code> - %s<br>
                            <code>{signup_firstname}</code> - %s<br>
                            <code>{signup_lastname}</code> - %s<br>
                            <code>{signup_email}</code> - %s<br>
                            <code>{site_name}</code> - %s<br>
                            <code>{site_url}</code> - %s',
                        __('Variables that can be used in template...', 'fdsus'),
                        __('Multi-line list of sign-up details such as date, sheet title, task title', 'fdsus'),
                        __('First name of user that signed up', 'fdsus'),
                        __('Last name of user that signed up', 'fdsus'),
                        __('Email of user that signed up', 'fdsus'),
                        __('Name of site as defined in Settings > General > Site Title', 'fdsus'),
                        __('URL of site', 'fdsus')
                    ),
                    'pro' => true
                ),
            )
        );

        $options['status_email'] = array(
            'id'      => 'status_email',
            'title'   => __('Status E-mail', 'fdsus') . (!Id::isPro() ? ' <span class="dls-sus-pro" title="Pro Feature">Pro</span>' : ''),
            'order'   => 70,
            'options' => array(
                array(
                    'label' => __('Enable Status E-mail', 'fdsus'),
                    'name'  => 'dls_sus_status_email',
                    'type'  => 'checkbox',
                    'note'  => __('Shows all signups for a sheet.  Sent when a user adds or removes a signup from the frontend.', 'fdsus'),
                    'pro'   => true
                ),
                array(
                    'label' => __('Subject', 'fdsus'),
                    'name'  => 'dls_sus_status_email_subject',
                    'type'  => 'text',
                    'note'  => 'If blank, defaults to... "' . SettingsModel::$defaultMailSubjects['status'] . '"',
                    'pro'   => true
                ),
                array(
                    'label' => __('From E-mail Address', 'fdsus'),
                    'name'  => 'dls_sus_status_email_from',
                    'type'  => 'text',
                    'note'  => __('If blank, defaults to WordPress email on file under Settings > General', 'fdsus'),
                    'pro'   => true
                ),
                array(
                    'label' => __('Send to main admin emails', 'fdsus'),
                    'name'  => 'dls_sus_status_to_admin',
                    'type'  => 'checkbox',
                    'note'  => __('E-mail address specified under Settings > General', 'fdsus'),
                    'pro'   => true
                ),
                array(
                    'label' => __('Send to "Sheet BCC" recipients', 'fdsus'),
                    'name'  => 'dls_sus_status_to_sheet_bcc',
                    'type'  => 'checkbox',
                    'note'  => __('These addresses will be added as a recipient only for sheets on which they are assigned.', 'fdsus'),
                    'pro'   => true
                ),
            )
        );

        $options['advanced'] = array(
            'id'      => 'advanced',
            'title'   => __('Advanced', 'fdsus'),
            'order'   => 80,
            'options' => array(
                array('Sheet URL Slug', 'dls_sus_sheet_slug', 'text', 'Will be used in permalinks for your frontend archive page as well as single sheets pages. Default is <code>sheet</code>  Ex: https://example.com/<code>sheet</code>/my-signup-sheet/'),
                array('User roles that can manage sheets', 'dls_sus_roles', 'checkboxes', '(Note: Administrators and Sign-up Sheet Managers can always manage sheets)', $roles),
                array('Re-run v2.1 Data Migration', 'dls_sus_rerun_migrate', 'button', '<span id="' . Id::PREFIX . '-rerun-migrate"></span>', array('href' => add_query_arg('migrate', 'rerun-2.1', $this->data->getSettingsUrl()))),
                array('Display Detailed Errors', 'dls_sus_detailed_errors', 'checkbox', '(Not recommended for production sites)'),
            )
        );

        $options['text_overrides'] = array(
            'id'      => 'text_overrides',
            'title'   => __('Text Overrides', 'fdsus'),
            'order'   => 90,
            'options' => array()
        );

        foreach (SettingsModel::$text as $key => $text) {
            $options['text_overrides']['options'][] = array($text['label'], 'dls_sus_text_' . $key, 'text', 'Default: ' . $text['default']);;
        }

        /**
         * Filter admin settings page options
         *
         * @param array $options
         *
         * @return array
         * @since 2.2
         */
        $options = apply_filters('fdsus_settings_page_options', $options);

        // Sort
        usort($options, array(&$this, 'sortByOrder'));
        foreach ($options as $key => $option) {
            // Include Pro settings
            if (!empty($option['options']) && is_array($option['options'])) {
                foreach ($option['options'] as $subKey => $subOption) {
                    if (!empty($subOption['pro'])) {
                        if (!Id::isPro()) {
                            $options[$key]['options'][$subKey]['label'] = '<span class="dls-sus-pro" title="Pro Feature">Pro</span> ' . $options[$key]['options'][$subKey]['label'];
                            $options[$key]['options'][$subKey]['name'] = 'pro_feature_' . (int)$key . '_' . (int)$subKey;
                        }
                        $options[$key]['options'][$subKey]['disabled'] = !Id::isPro();
                        $options[$key]['options'][$subKey]['class'] = Id::isPro() ? '' : 'fdsus-pro-setting';
                    }
                    if (isset($subOption['type']) && $subOption['type'] == 'repeater' && !empty($subOption['options']) && is_array($subOption['options'])) {
                        foreach ($subOption['options'] as $subSubKey => $subSubOption) {
                            if (!empty($subOption['pro'])) {
                                if (!Id::isPro()) {
                                    $options[$key]['options'][$subKey]['options'][$subSubKey]['name'] = 'pro_feature_' . (int)$key . '_' . (int)$subKey;
                                }
                                $options[$key]['options'][$subKey]['options'][$subSubKey]['disabled'] = !Id::isPro();
                                $options[$key]['options'][$subKey]['options'][$subSubKey]['class'] = Id::isPro() ? '' : 'fdsus-pro-setting';
                            }
                        }
                    }
                }
            }
            usort($options[$key]['options'], array(&$this, 'sortByOrder'));
        }
        reset($options);

        return $options;
    }

    /**
     * Page
     */
    public function page()
    {
        $caps = $this->data->get_add_caps_array(SheetModel::POST_TYPE);
        if (!current_user_can('manage_options') && !current_user_can($caps['read_post']))  {
            wp_die( __( 'You do not have sufficient permissions to access this page.', 'fdsus' ) );
        }

        if (!empty($_GET['migrate']) && $_GET['migrate'] == 'rerun-2.1') {
            $migrate = new Migrate();
            update_option($migrate->statusKey, array('state' => 'rerun'));
            delete_transient(Id::PREFIX . '_migration_running');

            delete_transient(Id::PREFIX . '_migration_timeout_rerun_count');
            $update = new DbUpdate();
            $update->scheduleAsyncUpdate();

            echo '<div class="dlsntc-notice dlsntc-info notice notice-info"><p class="dlssus-migrate-status">' . __('Sign-up Sheets database upgrade has been triggered.', 'fdsus') . '</p></div>';
        }

        $this->maybeProcessSave();

        $hidden_field_name = 'submit_hidden';
        ?>
        <div class="wrap dls_sus metabox-holder">
            <div id="icon-dls-sus" class="icon32"><br /></div>
            <h2><?php _e('Sign-up Sheets', 'fdsus'); ?> <?php if (Id::isPro()): ?><sup class="dls-sus-pro">Pro</sup><?php endif; ?> <?php _e('Settings', 'fdsus'); ?></h2>
            <p style="text-align: right;"><a href="#" class="dls-sus-expand-all-postbox"><?php _e('+ Expand All', 'fdsus'); ?></a></p>
            <form name="dls-sus-form" class="dls-sus-settings" method="post" action="">

                <?php
                $screen = get_current_screen();
                $metabox = new AdminMetaBoxController($screen->id);
                foreach ($this->getMetaBoxesData() as $metaBoxData) {
                    $metabox->add($metaBoxData);
                }
                $metabox->output();
                ?>
                <hr />
                <p class="submit">
                    <input type="hidden" name="<?php esc_attr_e($hidden_field_name); ?>" value="Y">
                    <input type="submit" name="Submit" class="button-primary" value="<?php esc_attr_e(__('Save Changes', 'fdsus')); ?>" />
                </p>

            </form>
        </div><!-- .wrap -->
        <?php
    }

    /**
     * Maybe process save
     *
     * @throws \Exception
     */
    public function maybeProcessSave()
    {
        $hidden_field_name = 'submit_hidden';
        if (!isset($_POST[$hidden_field_name]) || $_POST[$hidden_field_name] !== 'Y') {
            return;
        }

        $numberSaved = 0;
        foreach ($this->getMetaBoxesData() as $metaBoxData) {
            foreach ($metaBoxData['options'] as $o) {

                // Set variables
                if (!isset($o['name'])) {
                    $o['name'] = isset($o[1]) ? $o[1] : null;
                }
                
                $optionName = $o['name'];
                $optionValue = (isset($_POST[$optionName])) ? stripslashes_deep($_POST[$optionName]) : null;

                /**
                 * Action that runs before the settings page save event
                 *
                 * @param string $optionName
                 * @param array  $optionValue
                 *
                 * @since 2.2
                 */
                do_action('fdsus_settings_page_before_save', $optionName, $optionValue);

                /**
                 * Filters the optionValue prior to saving
                 *
                 * @param array  $optionValue
                 * @param string $optionName
                 *
                 * @since 2.2
                 */
                $optionValue = apply_filters('fdsus_settings_page_option_value_before_save', $optionValue, $optionName);

                $updated = update_option($optionName, $optionValue);
                if ($optionName == 'dls_sus_roles') $this->data->set_capabilities();
                $numberSaved++;

                // Set flag to flush rewrite on next page load
                if ( $optionName === 'dls_sus_sheet_slug' && $updated ) {
                    set_transient( Id::PREFIX . '_flush_rewrite_rules', true );
                }

                /**
                 * Action that runs after an option is saved
                 *
                 * @param string $optionName
                 * @param array  $optionValue
                 * @param int    $numberSaved
                 *
                 * @since 2.2
                 */
                do_action('fdsus_settings_page_after_save', $optionName, $optionValue, $numberSaved);

                if ($numberSaved === 1) {
                    echo '<div class="updated"><p><strong>'.__('Settings saved.', 'fdsus').'</strong></p></div>';
                }
            }
        }
    }

    /**
     * Sets proper email for bouncebacks
     *
     * @param $phpmailer
     */
    public function fixReturnPath($phpmailer)
    {
        $phpmailer->Sender = $phpmailer->From; // use the from email
    }

    /**
     * Sort by order
     *
     * @param array $a
     * @param array $b
     *
     * @return int
     */
    public function sortByOrder($a, $b)
    {
        if (!isset($a['order'])) {
            $a['order'] = 0;
        }
        if (!isset($b['order'])) {
            $b['order'] = 0;
        }
        $result = 0;
        if ($a['order'] > $b['order']) {
            $result = 1;
        } else {
            if ($a['order'] < $b['order']) {
                $result = -1;
            }
        }
        return $result;
    }
}