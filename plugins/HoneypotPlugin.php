<?php
/**
 * HoneypotPlugin for phplist.
 *
 * This file is a part of HoneypotPlugin.
 *
 * HoneypotPlugin is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * HoneypotPlugin is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * @category  phplist
 *
 * @license   http://www.gnu.org/licenses/gpl.html GNU General Public License, Version 3
 */

/**
 * Adds a honeypot field to the subscribe pages.
 *
 * The field carries a plausible name ("Organization" by default) but is hidden
 * from real visitors by moving it out of view with a css transform. Spam bots
 * that parse the html of a form and fill in every input they find will enter a
 * value, and the subscription is then rejected.
 *
 * Because the field is hidden with a transform (rather than "display: none" or
 * "visibility: hidden") the many bots that skip fields hidden in the usual way
 * still fall for it. It is also marked aria-hidden and removed from the tab
 * order so that screen reader and keyboard users never meet it.
 */
class HoneypotPlugin extends phplistPlugin
{
    const VERSION_FILE = 'version.txt';

    //# used when the configured field name is missing or cannot be used
    const DEFAULT_FIELD_NAME = 'organization';
    const DEFAULT_FIELD_LABEL = 'Organization';
    const DEFAULT_ERROR_MESSAGE = 'Sorry, your subscription could not be processed. Please check the information that you entered and try again.';

    /*
     *  Inherited variables
     */
    public $name = 'Honeypot';
    public $enabled = true;
    public $authors = 'insiderpie';
    public $description = 'Adds a hidden honeypot field to subscribe pages to block simple spam bots';
    public $documentationUrl = 'https://github.com/insiderpie/phplist-plugin-honeypot';

    /**
     * Settings are declared in the constructor so that the descriptions can be
     * translated with s().
     *
     * @var array
     */
    public $settings = array();

    /**
     * Form fields that phplist itself relies on. The honeypot must never use
     * one of these names, otherwise every genuine subscription would be
     * rejected.
     *
     * @var array
     */
    private $reservedNames = array(
        'email',
        'emailconfirm',
        'password',
        'password_check',
        'passwordreq',
        'subscribe',
        'update',
        'list',
        'htmlemail',
        'makeconfirmed',
        'login',
        'forgotpassword',
        'verificationcodex',
        'captcha_code',
        'formtoken',
        'id',
        'p',
        'pi',
        'page',
    );

    public function __construct()
    {
        $this->coderoot = dirname(__FILE__).'/'.__CLASS__.'/';
        $this->settings = array(
            'honeypot_enable' => array(
                'description' => s('Add the honeypot field to subscribe pages'),
                'type' => 'boolean',
                'value' => 1,
                'allowempty' => true,
                'category' => 'Honeypot',
            ),
            'honeypot_field_name' => array(
                'description' => s('Name of the honeypot field'),
                'type' => 'text',
                'value' => self::DEFAULT_FIELD_NAME,
                'allowempty' => false,
                'category' => 'Honeypot',
            ),
            'honeypot_field_label' => array(
                'description' => s('Label that is displayed for the honeypot field'),
                'type' => 'text',
                'value' => self::DEFAULT_FIELD_LABEL,
                'allowempty' => false,
                'category' => 'Honeypot',
            ),
            'honeypot_error_message' => array(
                'description' => s('Message to display when the honeypot field has been filled in'),
                'type' => 'text',
                'value' => self::DEFAULT_ERROR_MESSAGE,
                'allowempty' => false,
                'category' => 'Honeypot',
            ),
            'honeypot_eventlog' => array(
                'description' => s('Log an event for each rejected subscription'),
                'type' => 'boolean',
                'value' => 1,
                'allowempty' => true,
                'category' => 'Honeypot',
            ),
            'honeypot_copyadmin' => array(
                'description' => s('Send an email to the admin for each rejected subscription'),
                'type' => 'boolean',
                'value' => 0,
                'allowempty' => true,
                'category' => 'Honeypot',
            ),
        );
        $this->version = (is_file($f = $this->coderoot.self::VERSION_FILE))
            ? trim(file_get_contents($f))
            : '';

        parent::__construct();
    }

    /*
     * Private functions
     */

    /**
     * The name of the honeypot field, guaranteed to be usable in a form.
     *
     * @return string
     */
    private function fieldName()
    {
        $name = trim((string) getConfig('honeypot_field_name'));

        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) {
            return self::DEFAULT_FIELD_NAME;
        }

        //# never take over the name of a field that phplist needs itself
        if (in_array(strtolower($name), $this->reservedNames) || preg_match('/^attribute\d+$/i', $name)) {
            return self::DEFAULT_FIELD_NAME;
        }

        return $name;
    }

    /**
     * The label of the honeypot field. It has to look like a genuine field.
     *
     * @return string
     */
    private function fieldLabel()
    {
        $label = trim((string) getConfig('honeypot_field_label'));

        return $label !== '' ? $label : self::DEFAULT_FIELD_LABEL;
    }

    /**
     * Whether the subscribe page has the honeypot field enabled.
     *
     * Pages that were created before the plugin was installed have no setting,
     * for those the field is included.
     *
     * @param array $pageData subscribe page fields
     *
     * @return bool
     */
    private function isIncluded($pageData)
    {
        if (!is_array($pageData) || !array_key_exists('honeypot_include', $pageData)) {
            return true;
        }

        return (bool) $pageData['honeypot_include'];
    }

    /**
     * Whether the current request is a signup request, i.e. a subscribe page
     * has been requested or submitted.
     *
     * @return bool
     */
    private function isSubscribeRequest()
    {
        $page = isset($_GET['p']) ? $_GET['p'] : '';

        return in_array($page, array('subscribe', 'asubscribe'), true);
    }

    /**
     * The value that was submitted for the honeypot field.
     *
     * @return string|null null when the field was not submitted at all
     */
    private function submittedValue()
    {
        $name = $this->fieldName();

        foreach (array($_POST, $_GET) as $request) {
            if (!is_array($request) || !array_key_exists($name, $request)) {
                continue;
            }
            $value = $request[$name];
            if (is_array($value)) {
                //# a bot may post the field as an array, which is always wrong
                $value = implode('', array_map('strval', $value));
            }

            return (string) $value;
        }

        return null;
    }

    /**
     * The html of the honeypot field.
     *
     * The wrapper is positioned outside of the viewport and scaled to nothing
     * with a css transform. Deliberately not "display: none" or
     * "visibility: hidden", as bots skip those.
     *
     * @return string
     */
    private function honeypotHtml()
    {
        $name = htmlspecialchars($this->fieldName(), ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($this->fieldLabel(), ENT_QUOTES, 'UTF-8');
        $style = 'width:1px;height:1px;overflow:hidden;'
            . 'transform:scale(0.01) translateY(-9999px);transform-origin:0 0;';

        return sprintf(
            '<div aria-hidden="true" style="%s">'
            .'<label for="%s">%s</label>'
            .'<input type="text" id="%s" name="%s" value="" size="20" tabindex="-1"'
            .' autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"'
            .' data-lpignore="true" data-1p-ignore="true" />'
            .'</div>',
            $style,
            $name,
            $label,
            $name,
            $name
        );
    }

    /**
     * Record a rejected subscription in the event log and, when configured, in
     * an email to the admin.
     *
     * @param string $email the email address that was submitted
     */
    private function logRejection($email)
    {
        $text = sprintf(
            'honeypot: subscription rejected, field "%s" was filled in%s',
            $this->fieldName(),
            $email !== '' ? ' for '.$email : ''
        );
        if (isset($_SERVER['REMOTE_ADDR'])) {
            $text .= ' from '.$_SERVER['REMOTE_ADDR'];
        }

        if (getConfig('honeypot_eventlog')) {
            logEvent($text);
        }

        if (getConfig('honeypot_copyadmin')) {
            $body = <<<END
A subscription attempt has been rejected because the honeypot field was filled in.

$text
END;
            sendAdminCopy(s('subscription rejected by the honeypot field'), $body);
        }
    }

    /*
     * Public functions
     */

    /**
     * Provide the dependencies for enabling this plugin.
     *
     * @return array
     */
    public function dependencyCheck()
    {
        return array(
            'phpList version 3.3.0 or later' => version_compare(VERSION, '3.3.0') >= 0,
        );
    }

    public function adminmenu()
    {
        return array();
    }

    /**
     * Provide the honeypot field to be included in a subscribe page.
     *
     * @param array $pageData subscribe page fields
     * @param int   $userID   user id
     *
     * @return string
     */
    public function displaySubscriptionChoice($pageData, $userID = 0)
    {
        if (!getConfig('honeypot_enable')) {
            return '';
        }

        if (!$this->isSubscribeRequest()) {
            return '';
        }

        if (!$this->isIncluded($pageData)) {
            return '';
        }

        return $this->honeypotHtml();
    }

    /**
     * Reject a subscription when the honeypot field has been filled in.
     *
     * The field is checked even when it was not included in the subscribe page,
     * as no genuine visitor of such a page can submit a value for it.
     *
     * @param array $pageData subscribe page fields
     *
     * @return string an error message to be displayed or an empty string
     *                when validation is successful
     */
    public function validateSubscriptionPage($pageData)
    {
        if (!getConfig('honeypot_enable')) {
            return '';
        }

        if (!$this->isSubscribeRequest()) {
            return '';
        }

        $value = $this->submittedValue();

        //# the field was not submitted, or it was left empty, so this is fine
        if ($value === null || trim($value) === '') {
            return '';
        }

        $email = '';
        if (isset($_POST['email']) && is_string($_POST['email'])) {
            $email = trim($_POST['email']);
        } elseif (isset($_GET['email']) && is_string($_GET['email'])) {
            $email = trim($_GET['email']);
        }

        $this->logRejection($email);

        $message = trim((string) getConfig('honeypot_error_message'));

        return $message !== '' ? $message : self::DEFAULT_ERROR_MESSAGE;
    }

    /**
     * Provide the honeypot options when editing a subscribe page.
     *
     * @param array $pageData subscribe page fields
     *
     * @return string additional html
     */
    public function displaySubscribepageEdit($pageData)
    {
        $include = $this->isIncluded($pageData);

        return sprintf(
            '<br/><input type="checkbox" name="honeypot_include" id="honeypot_include" value="1" %s />'
            .' <label for="honeypot_include">%s</label><br/>',
            $include ? 'checked="checked"' : '',
            s('Include the honeypot field in this subscribe page')
        );
    }

    /**
     * Save the honeypot settings of a subscribe page.
     *
     * @param int $id subscribe page id
     */
    public function processSubscribePageEdit($id)
    {
        $include = empty($_POST['honeypot_include']) ? 0 : 1;

        Sql_Query(sprintf(
            'replace into %s (id, name, data) values(%d, "honeypot_include", "%d")',
            $GLOBALS['tables']['subscribepage_data'],
            (int) $id,
            $include
        ));
    }
}
