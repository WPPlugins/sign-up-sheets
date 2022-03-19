<?php
/**
 * Admin Page: Help
 */

namespace FDSUS\Controller\Admin;

use FDSUS\Controller\Migrate;
use WP_Error;
use FDSUS\Id;
use FDSUS\Model\Data;
use FDSUS\Model\Sheet as SheetModel;

class Help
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
        $caps = $this->data->get_add_caps_array(SheetModel::POST_TYPE);

        add_submenu_page(
            'edit.php?post_type='
            . SheetModel::POST_TYPE,
            esc_html__('Sign-up Sheets Help', 'fdsus'),
            esc_html__('Help', 'fdsus'),
            $caps['read_post'],
            Id::PREFIX . '-help',
            array(&$this, 'page')
        );
    }

    /**
     * Page
     */
    public function page()
    {
        $caps = $this->data->get_add_caps_array(SheetModel::POST_TYPE);
        if (!current_user_can($caps['read_post'])) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.'));
        }

        $mail_result = $this->processEmailTest();

        echo '
            <div class="wrap dls_sus">
                <div id="icon-dls-sus" class="icon32"><br /></div>
                <h2>' . esc_html__('Sign-up Sheets', 'fdsus') . (Id::isPro() ? ' <sup class="dls-sus-pro">Pro</sup>' : '') . ' ' . esc_html__('Help', 'fdsus') . '</h2>
        ';

        if (is_wp_error($mail_result)) {
            echo '<div class="error"><p>'
                . implode('</p></div><div class="error"><p>', $mail_result->get_error_messages())
                . '</p></div>';
        } elseif ($mail_result === true) {
            echo '<div class="updated"><p>Test email successfully sent by WordPress.</p></div>';
        }
        ?>

        <h3>Need Help?</h3>
        <ol>
            <li>View the <a href="https://www.fetchdesigns.com/sign-up-sheets-wordpress-plugin/#faq" target="_blank">Frequently Asked Questions</a></li>
            <li>View and post questions on the <a href="https://www.fetchdesigns.com/forums/forum/sign-up-sheets-support/">Support Forum</a></li>
            <li>Didn't find your answer with any of the above options? <a href="https://www.fetchdesigns.com/contact/" target="_blank">Email Fetch Designs</a></li>
        </ol>

        <?php
        $theme = wp_get_theme();
        $all_options = wp_load_alloptions();
        $sus_options = array();
        $sus_options_display['oneline'] = null;
        $sus_options_display['multiline'] = null;
        if (!empty($all_options) && is_array($all_options)) {
            foreach ($all_options as $key => $value) {
                if (strpos($key, 'dls_sus_') !== 0 && strpos($key, 'dlssus_') !== 0) {
                    continue;
                }
                switch ($key) {
                    // Skip sensitive data
                    case 'dls_sus_recaptcha_public_key':
                    case 'dls_sus_recaptcha_private_key':
                        break;
                    // Multi-line
                    case 'dls_sus_email_message':
                    case 'dls_sus_reminder_email_message':
                    case 'dls_sus_removed_email_message':
                    case 'dls_sus_custom_fields':
                    case 'dls_sus_custom_task_fields':
                    case 'dls_sus_roles':
                        $sus_options['multiline'][$key] = $value;
                        $sus_options_display['multiline'] .= "\n# " . str_replace('dls_sus_', '', $key) . PHP_EOL
                            . print_r(maybe_unserialize($value), true) . PHP_EOL;
                        break;
                    // One-line
                    default:
                        $sus_options['oneline'][$key] = $value;
                        $sus_options_display['oneline'] .= str_replace('dlssus_', '', str_replace('dls_sus_', '', $key))
                            . ": $value\n    ";
                }
            }
            reset($all_options);
        }
        $plugins = get_plugins();
        $active_plugins = get_option('active_plugins', array());
        $plugins_display = null;
        if (!empty($plugins) && is_array($plugins)) {
            $pluginCount = 0;
            foreach ($plugins as $pluginPath => $plugin) {
                $pluginCount++;
                if (!in_array($pluginPath, $active_plugins)) {
                    continue;
                }
                $firstPlugin = ($plugins_display === null);
                $plugins_display .= $plugin['Name'] . ': ' . $plugin['Version'] . " <{$plugin['PluginURI']}>";
                if (!$firstPlugin) {
                    $plugins_display .= PHP_EOL . "    ";
                }
            }
            reset($plugins);
        }

        // Migration Display
        $migrate = new Migrate();
        $migrationDisplay = print_r($migrate->getOverview(), true);

        // Output System Information
        echo '
            <h3>System Information</h3>
            <p>Details about your system are compiled below.  We may request this information to help us troubleshoot your support request.</p>
            <textarea readonly="readonly" class="dls-sus-system-info" rows="25" onclick="this.focus(); this.select();">### Begin System Information ###

    -- General Settings
    Site URL:               ' . site_url() . '
    Home URL:               ' . home_url() . '
    Is Multisite:           ' . (is_multisite() ? 'Yes' : 'No') . '
    WordPress Version:      ' . get_bloginfo('version') . '
    Permalink Structure:    ' . get_option('permalink_structure') . '
    Admin Email:            ' . get_option('admin_email') . '
    Date Format:            ' . get_option('date_format') . '
    Time Format:            ' . get_option('time_format') . '
    Time Zone String:       ' . get_option('timezone_string') . '

    -- Theme Information
    Name:                   ' . $theme->name . '
    Version:                ' . $theme->version . '
    Author:                 ' . $theme->display('Author', false) . '
    Author URI:             ' . $theme->display('AuthorURI') . '
    Parent:                 ' . $theme->parent_theme . '

    -- System and User Information
    PHP Version:            ' . phpversion() . '
    User Agent String:      ' . $_SERVER['HTTP_USER_AGENT'] . '
    Software:               ' . $_SERVER['SERVER_SOFTWARE'] . '
    Max Execution Time:     ' . ini_get('max_execution_time') . ' seconds

    -- Active WordPress Plugins
    ' . $plugins_display . '

    -- Sign-up Sheets Settings
    ' . $sus_options_display['oneline'] . '

    -- Sign-up Sheets Additional Settings
    ' . $sus_options_display['multiline'] . '

    -- 2.0-2.1 Migration
    ' . $migrationDisplay . '

    ### End System Information ###</textarea>
        ';


        $from = get_option('dls_sus_email_from');
        if (empty($from)) {
            $from = get_bloginfo('admin_email');
        }
        echo '
            <h3>Email Test</h3>
            <p>Having trouble with emails sending on your site? Use this quick for to test your site with sending emails to different recipients.</p>
            <p>If the test email is successfully sent by WordPress, but still not being received...</p>
            <ol>
                <li>Ask the recipient to check their SPAM mailbox or SPAM filters.  Your "From" address may need to be added to their list of safe senders.</li>
                <li>Check with your host to see if they can trace emails being sent from your site.  It is possible your emails are being delayed or blacklisted by your recipient\'s mail host.</li>
                <li>Try sending email via SMTP instead by using a plugin like <a href="https://wordpress.org/plugins/easy-wp-smtp/" target="_blank">Easy WP SMTP</a>.</li>
                <li>Try sending email via a 3rd party service like <a href="https://www.mailgun.com/" target="_blank">Mailgun</a> with the <a href="https://wordpress.org/plugins/mailgun/" target="_blank">Mailgun for WordPress plugin</a></li>
            </ol>
            <form method="post" action="' . $_SERVER['REQUEST_URI'] . '" class="dlssus-email-test">
                <fieldset>
                    <p>
                        <label for="from">From</label><br />
                        <input type="email" name="from" id="from" value="' . $from . '" />
                    </p>
                    <p>
                        <label for="recipient">To</label><br />
                        <input type="email" name="recipient" id="recipient" value="" />
                    </p>
                    <p>
                        <label>Message</label><br />
                        <textarea name="message" rows="3">This is a test email.</textarea>
                    </p>
                    <p>
                        <input type="checkbox" name="return_path" id="return_path" value="true" checked="checked" />
                        <label for="return_path">Send bounced messages to "From" address</label>
                    </p>
                    <input type="hidden" name="mode" value="submitted" />
                    <input type="submit" value="Send" class="button" />
                </fieldset>
            </form>
        ';

        echo '</div><!-- .wrap -->';
    }

    /**
     * If necessary, process sending the email test message
     *
     * @return WP_Error|bool|null
     */
    private function processEmailTest()
    {
        if (!isset($_POST['mode']) || $_POST['mode'] != 'submitted') {
            return null;
        }

        add_filter('wp_mail_from', array($this, 'getEmailTestFrom'));
        add_filter('wp_mail_from_name', array($this, 'getEmailTestFromName'));
        $mail_result = wp_mail(
            $_POST['recipient'], 'Test Email',
            $_POST['message'] . "\n\n---\nThis is a test message sent from the Sign-up Sheets Help section."
        );
        add_filter('wp_mail_from', array($this, 'getEmailTestFrom'));
        add_filter('wp_mail_from_name', array($this, 'getEmailTestFromName'));

        if (!$mail_result) {
            global $ts_mail_errors;
            global $phpmailer;
            if (!isset($ts_mail_errors)) {
                $ts_mail_errors = array();
            }
            if (isset($phpmailer)) {
                $ts_mail_errors[] = $phpmailer->ErrorInfo;
            }
            return new WP_Error(
                Id::PREFIX . 'test_email_error',
                esc_html__('Error sending email.', 'fdsus')
                . '.. ' . implode(' --- ', $ts_mail_errors)
            );
        }

        return $mail_result;
    }

    /**
     * Get From address for email test
     *
     * @return string
     */
    public function getEmailTestFrom()
    {
        return $_POST['from'];
    }

    /**
     * Get From Name for emails
     *
     * @return string
     */
    public function getEmailTestFromName()
    {
        return wp_specialchars_decode(get_option('blogname'), ENT_QUOTES);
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

}
