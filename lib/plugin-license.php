<?php

/*
 Library for enforce Plugin licensing rules.

Which are:

- Product is inactive until an active  key is entered.
- Once the key is expired, user will still be able to use the product, but will not be able to update until a new active key in entered.
- Hide update link if key is expired.
- Check for expiration each time a new user visits the site (starts a new session).



Usage:


    --Grab the class:

            if (!class_exists('\DLS_plugin_license')) require_once dirname(__FILE__).'/lib/dls-plugin-licensing.php';


    --Instantiate the class in the constructor of the plugin

        $this->license = new \DLS_plugin_license(
            'Error Manager Pro – WordPress Plugin',
            "DLS_Error_Pro",
            "2.0",
            "https://www.dlssoftwarestudios.com/downloads/error-manager-pro-wordpress-plugin",
            __FILE__);


    --Initialize the licensing. (Only needs to be done once, per plugin.  So only use in the primary plugin file.)

        $this->license->init();


    --Then simply check for a valid license where ever needed.

        if(!$this->license->isValid()){

                //Do what needs to be done.

        }


*/

namespace FDSUS\Lib;

use FDSUS\Lib\EddSlPluginUpdater as EddSlPluginUpdater;

class PluginLicense
{

    private $plugin_prefix;
    private $version;
    private $plugin_name;
    private $author;
    private $store_url;
    private $plugin_file;
    private $activationUrl;
    private $pluginHomepage;
    private $pluginSlug;

    public function getPluginPrefix()
    {
        return $this->plugin_prefix;
    }

    public function getVersion()
    {
        return $this->version;
    }

    public function getPluginName()
    {
        return $this->plugin_name;
    }

    public function getAuthor()
    {
        return $this->author;
    }

    public function getStoreUrl()
    {
        return $this->store_url;
    }

    /**
     * Constructor
     *
     * @param string $plugin_name
     * @param string $plugin_prefix
     * @param string $version
     * @param string $store_url
     * @param string $plugin_file
     * @param string $pluginSlug
     * @param string $activationUrl
     */
    public function __construct($plugin_name, $plugin_prefix, $version, $store_url, $plugin_file, $activationUrl, $pluginSlug, $homepage = '')
    {
        $this->plugin_prefix = $plugin_prefix;
        $this->version = $version;
        $this->plugin_name = $plugin_name;
        $this->author = 'Fetch Designs';
        $this->store_url = $store_url;
        $this->plugin_file = $plugin_file;
        $this->activationUrl = $activationUrl;
        $this->pluginSlug = $pluginSlug;
        $this->pluginHomepage = !empty($homepage) ? $homepage : $store_url;
    }

    public function init()
    {
        add_action('admin_init', array(&$this, 'updater'));
        add_action('admin_notices', array(&$this, 'notice'));
        add_filter('site_transient_update_plugins', array(&$this, 'modifyUpdateTransient'), 11, 2);
        add_filter('pre_set_site_transient_update_plugins', array(&$this, 'modifyUpdateTransient'), 11, 2);
        add_filter('in_plugin_update_message-' . plugin_basename($this->plugin_file), array(&$this, 'appendToUpdateMessage'), 10, 2);
        add_filter('plugins_api_result', array(&$this, 'fixHomepage'), 10, 3);
        add_filter('plugins_update_check_locales', array(&$this, 'checkLicenseStatusOnPluginUpdate'));
    }

    /**
     * Admin notice for license activation
     */
    public function notice()
    {
        if ($this->isValid()) return;

        $shortName = str_replace('– WordPress Plugin', '', $this->plugin_name);

        switch ($this->getStatus()) {
            case 'expired':
                $msg = sprintf(
                    /* translators: %1$s is replaced with the name of the plugin, %2$s is replaced with the URL for the plugin homepage, %3$s is replaced with a link to the plugin settings page */
                    __('Your %1$s license has expired. <a href="%2$s" target="_blank">Purchase a new license</a> and then activate using the new license key on the <a href="%3$s">Settings</a> page to allow updates and support.', 'fdsus'),
                    $shortName,
                    esc_url($this->pluginHomepage),
                    esc_url($this->activationUrl)
                );
                break;
            default:
                // No record of activation
                $msg = sprintf(
                    /* translators: %1$s is replaced with the name of the plugin, %2$s is replaced with a link to the plugin settings page */
                    __('The %1$s license is not active. Activate on the <a href="%2$s">Settings</a> page to allow updates and support.', 'fdsus'),
                    $shortName,
                    esc_url($this->activationUrl)
                );
        }

        echo '<div class="notice notice-warning"><p>' . $msg . '</p></div>';
    }

    /**
     * Check to see if they had a license.
     *
     * Returns true if they at one time had a license, whether it is expired or not.
     * The license_key is only populated at registration time.  So if this has any kind of value
     * it there must have been a valid license at one time.
     *
     * Useful if you want to only deactivate features if the product never licensed.
     *
     * @return bool
     */
    public function check_historical()
    {
        $license = trim(get_option($this->plugin_prefix . '_license_key'));
        return (empty($license)) ? false : true;
    }

    /**
     * Check the status of the License as far as the database is concerned.
     * It checks without contacting EDD.
     *
     * @return bool
     */
    public function isValidCached()
    {
        // Retrieve the license from the database
        $license = trim(get_option($this->plugin_prefix . '_license_key'));
        if (empty($license)) {
            return false;
        }
        $license_status = trim(get_option($this->plugin_prefix . '_license_status'));

        return ($license_status != 'valid') ? false : true;
    }

    /**
     * Check the status of the license against the Easy Digital Download API unless cache is available.
     * The cache prevents the API from happening too often.
     *
     * @param bool $force an API check of the license
     *
     * @return bool
     */
    public function isValid($force = false)
    {
        // Check cache
        if (!$force
            && false !== ($value = get_transient($this->plugin_prefix . '_last_status_last_updated'))
            && ($cachedStatus = get_option($this->plugin_prefix . '_license_status'))
        ) {
            return $this->isValidCached();
        }

        // Retrieve the license from the database
        $license = trim(get_option($this->plugin_prefix.'_license_key'));

        // Data to send in our API request
        $api_params = array(
            'edd_action' => 'check_license',
            'license' => $license,
            'item_name' => urlencode($this->plugin_name)
        );

        // Call the custom API
        $response = wp_remote_get(add_query_arg($api_params, $this->store_url), array('timeout' => 15, 'sslverify' => true));
        if (is_wp_error($response)) {
            // Set error values to prevent re-checking every page load
            update_option($this->plugin_prefix . '_license_status', 'error');
            set_transient($this->plugin_prefix . '_last_status_last_updated', current_time('mysql'), 12 * HOUR_IN_SECONDS);
            return false;
        }

        $license_data = json_decode(wp_remote_retrieve_body($response));

        // $license_data->license will be either "valid" or "invalid"
        update_option($this->plugin_prefix.'_license_status', $license_data->license);
        set_transient($this->plugin_prefix . '_last_status_last_updated', current_time('mysql'), 12 * HOUR_IN_SECONDS);

        return ($license_data->license == 'valid') ? true : false;
    }

    /**
     * Activate License
     *
     * @param string $name
     * @param string $license
     * @return bool
     */
    public function activate($name, $license = null)
    {
        // run a quick security check
        //if(!check_admin_referer($name.'_nonce', $name.'_nonce')) return; // get out if we didn't click the Activate button
        // retrieve the license from the database
        if (empty($license)) $license = trim(get_option($this->plugin_prefix.'_license_key'));
        // data to send in our API request
        $api_params = array(
            'edd_action' => 'activate_license',
            'license' => $license,
            'item_name' => urlencode($this->plugin_name)
        );

        // Call the custom API
        $response = wp_remote_get(add_query_arg($api_params, $this->store_url), array('timeout' => 15, 'sslverify' => true));

        // make sure the response came back okay
        if (is_wp_error($response)) return false;

        // decode the license data
        $license_data = json_decode(wp_remote_retrieve_body($response));

        // $license_data->license will be either "valid" or "invalid"
        $this->setStatus($license_data->license);
        return ($license_data->license == 'valid') ? true : false;
    }

    /**
     * Deactivate License
     *
     * @param string $name
     * @param string $license
     * @return bool
     */
    public function deactivate($name, $license = null)
    {
        // run a quick security check
        //if(!check_admin_referer($name.'_nonce', $name.'_nonce')) return; // get out if we didn't click the Activate button
        // retrieve the license from the database
        if (empty($license)) $license = trim(get_option($this->plugin_prefix.'_license_key'));
        // data to send in our API request
        $api_params = array(
            'edd_action' => 'deactivate_license',
            'license' => $license,
            'item_name' => urlencode($this->plugin_name)
        );
        // Call the custom API
        $response = wp_remote_get(add_query_arg($api_params, $this->store_url), array('timeout' => 15, 'sslverify' => true));
        // make sure the response came back okay
        if (is_wp_error($response)) return false;
        // decode the license data
        $license_data = json_decode(wp_remote_retrieve_body($response));
        // $license_data->license will be either "deactivated" or "failed"
        if ($license_data->license == 'deactivated') {
            return delete_option($this->plugin_prefix.'_license_status');
        }
    }

    /**
     * Initialize the auto updater
     */
    public function updater()
    {
        $this->isValid();

        $license_key = trim(get_option($this->plugin_prefix.'_license_key', null));
        new EddSlPluginUpdater($this->store_url, $this->plugin_file, array(
                'version' => $this->version, // current version number
                'license' => $license_key, // license key (used get_option above to retrieve from DB)
                'item_name' => $this->plugin_name, // name of this plugin
                'author' => $this->author // author of this plugin
            )
        );
    }

    /**
     * Get license status
     */
    public function getStatus()
    {
        return get_option($this->plugin_prefix . '_license_status');
    }

    /**
     * Get license
     */
    public function get()
    {
        return get_option($this->plugin_prefix . '_license_key');
    }

    /**
     * Set license status
     *
     * @param $value
     *
     * @return bool
     */
    public function setStatus($value)
    {
        return update_option($this->plugin_prefix . '_license_status', $value);
    }

    /**
     * Set license
     *
     * @param $key
     *
     * @return bool
     */
    public function set($key)
    {
        return update_option($this->plugin_prefix . '_license_key', $key);
    }

    /**
     * Changes update output based on license key status
     *
     * @param mixed  $value     New value of site transient.
     * @param string $transient Transient name.
     *
     * @return \stdClass value
     */
    public function modifyUpdateTransient($value, $transient)
    {
        $pluginBaseName = plugin_basename($this->plugin_file);

        if (!is_object($value)
            || !isset($value->response)
            || !isset($value->response[$pluginBaseName])
            || !is_object($value->response[$pluginBaseName])
        ) {
            return $value;
        }

        $value->response[$pluginBaseName]->homepage = $this->pluginHomepage;

        if (!$this->isValid()) {
            $value->response[$pluginBaseName]->download_link = '';
            $value->response[$pluginBaseName]->package = '';
        }

        return $value;
    }

    /**
     * Append message to update plugins page
     *
     * @param $plugin
     * @param $version_info
     */
    public function appendToUpdateMessage($plugin, $version_info)
    {
        if ($this->isValid()) {
            return;
        }

        /* translators: %s is replaced with the URL to the Sign-up Sheets homepage */
        echo sprintf(__(' <br>To get the latest update, <a href="%s" target="_blank">purchase a new license</a>.', 'fdsus'),
            esc_url($this->pluginHomepage)
        );
    }

    /**
     * Fix homepage on update popup
     *
     * If `$action` is 'query_plugins' or 'plugin_information', an object MUST be passed.
     * If `$action` is 'hot_tags' or 'hot_categories', an array should be passed.
     *
     * @param array|object|\WP_Error $result The result object or array. Default false.
     * @param string                 $action The type of information being requested from the Plugin Installation API.
     * @param object                 $args   Plugin API arguments.
     *
     * @return object
     */
    public function fixHomepage($result, $action, $args)
    {
        if (!$result || $action !== 'plugin_information'
            || (is_array($result) && $result['slug'] !== $this->pluginSlug)
            || (is_object($result) && $result->slug !== $this->pluginSlug)
        ) {
            return $result;
        }

        $result->homepage = $this->pluginHomepage;
        return $result;
    }

    /**
     * @param array $locales Plugin locales. Default is all available locales of the site.
     *
     * @return array
     */
    public function checkLicenseStatusOnPluginUpdate($locales)
    {
        if (!empty($_GET['force-check'])) {
            $this->isValid();
        }

        return $locales;
    }

}