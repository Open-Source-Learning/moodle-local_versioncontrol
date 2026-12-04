<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Behat steps for local_versioncontrol.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\WebDriverBy;

/**
 * Behat steps for local_versioncontrol.
 *
 * The screenshot steps produce the images used in the plugin's documentation. They only do anything when the
 * LOCAL_VERSIONCONTROL_SCREENSHOT_DIR environment variable is set and the browser is Chrome, so they are harmless
 * in normal test runs.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_versioncontrol extends behat_base {
    /** @var int Width of the screen used for documentation screenshots, in CSS pixels. */
    const VIEWPORT_WIDTH = 1280;

    /** @var int Height of the screen used for documentation screenshots, in CSS pixels. */
    const VIEWPORT_HEIGHT = 900;

    /**
     * Get the Chrome DevTools driver, or null if screenshots are not wanted or not possible.
     *
     * @return ChromeDevToolsDriver|null
     */
    protected function get_devtools(): ?ChromeDevToolsDriver {
        if (!getenv('LOCAL_VERSIONCONTROL_SCREENSHOT_DIR') || !$this->running_javascript()) {
            return null;
        }

        $driver = $this->getSession()->getDriver();
        if (!method_exists($driver, 'getWebDriver')) {
            return null;
        }

        $webdriver = $driver->getWebDriver();
        if ($webdriver->getCapabilities()->getBrowserName() !== 'chrome') {
            return null;
        }

        return new ChromeDevToolsDriver($webdriver);
    }

    /**
     * Give the browser a fixed, high resolution viewport so documentation screenshots are consistent and sharp.
     *
     * @Given /^I prepare the browser for documentation screenshots$/
     */
    public function i_prepare_the_browser_for_documentation_screenshots(): void {
        $devtools = $this->get_devtools();
        if (!$devtools) {
            return;
        }

        $this->set_viewport($devtools, self::VIEWPORT_HEIGHT);
    }

    /**
     * Set the size of the emulated screen.
     *
     * @param ChromeDevToolsDriver $devtools The DevTools driver.
     * @param int $height The height in CSS pixels.
     */
    protected function set_viewport(ChromeDevToolsDriver $devtools, int $height): void {
        $devtools->execute('Emulation.setDeviceMetricsOverride', [
            'width' => self::VIEWPORT_WIDTH,
            'height' => $height,
            'deviceScaleFactor' => 2,
            'mobile' => false,
        ]);
    }

    /**
     * Hide elements of the page that would only be distracting in a documentation screenshot.
     *
     * @Given /^I hide "(?P<selector_string>(?:[^"]|\\")*)" for documentation screenshots$/
     * @param string $selector A CSS selector.
     */
    public function i_hide_for_documentation_screenshots(string $selector): void {
        if (!$this->get_devtools()) {
            return;
        }

        $this->getSession()->executeScript('document.querySelectorAll(' . json_encode($selector) . ')
            .forEach(el => el.style.setProperty("display", "none", "important"));');
    }

    /**
     * Give the site a realistic name for documentation screenshots.
     *
     * @Given /^the site is named "(?P<name_string>[^"]*)" for documentation screenshots$/
     * @param string $name The site name.
     */
    public function the_site_is_named_for_documentation_screenshots(string $name): void {
        global $DB;

        $DB->update_record('course', (object) ['id' => SITEID, 'fullname' => $name, 'shortname' => $name]);
        purge_all_caches();
    }

    /**
     * Save a screenshot of the main content of the page for the documentation.
     *
     * @Given /^I save a documentation screenshot "(?P<name_string>[^"]*)"$/
     * @param string $name The file name, without extension.
     */
    public function i_save_a_documentation_screenshot(string $name): void {
        $this->i_save_a_documentation_screenshot_of($name, '#page-wrapper', 'css_element');
    }

    /**
     * Save a screenshot of one element of the page for the documentation.
     *
     * @Given /^I save a documentation screenshot "(?P<name_string>[^"]*)" of "(?P<element_string>(?:[^"]|\\")*)" "(?P<selector_string>[^"]*)"$/
     * @param string $name The file name, without extension.
     * @param string $element The element locator.
     * @param string $selectortype The selector type.
     */
    public function i_save_a_documentation_screenshot_of(string $name, string $element, string $selectortype): void {
        $devtools = $this->get_devtools();
        if (!$devtools) {
            return;
        }

        $node = $this->get_selected_node($selectortype, $element);
        $this->wait_for_pending_js();

        // Hide things that would only be distracting in the documentation.
        $this->getSession()->executeScript("
            document.querySelectorAll(
                '.toast-wrapper, #page-footer, .btn-footer-popover, .footer-popover, .initialbar, .resettable'
            )
                .forEach(el => el.style.setProperty('display', 'none', 'important'));
            document.activeElement && document.activeElement.blur && document.activeElement.blur();
        ");

        // Make the viewport tall enough to show the whole page, so nothing moves when the screenshot is taken.
        $height = (int) $this->getSession()->evaluateScript('return document.documentElement.scrollHeight;');
        $this->set_viewport($devtools, max(self::VIEWPORT_HEIGHT, $height));
        $this->getSession()->wait(500);

        $webdriver = $this->getSession()->getDriver()->getWebDriver();
        $rect = $webdriver->executeScript(
            'const r = arguments[0].getBoundingClientRect();
            return {x: r.left + window.scrollX, y: r.top + window.scrollY, width: r.width, height: r.height};',
            [$webdriver->findElement(WebDriverBy::xpath($node->getXpath()))]
        );

        $padding = 8;
        $result = $devtools->execute('Page.captureScreenshot', [
            'format' => 'png',
            'clip' => [
                'x' => max(0, $rect['x'] - $padding),
                'y' => max(0, $rect['y'] - $padding),
                'width' => $rect['width'] + 2 * $padding,
                'height' => $rect['height'] + 2 * $padding,
                'scale' => 1,
            ],
        ]);
        $this->set_viewport($devtools, self::VIEWPORT_HEIGHT);

        $dir = rtrim(getenv('LOCAL_VERSIONCONTROL_SCREENSHOT_DIR'), '/');
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents("{$dir}/{$name}.png", base64_decode($result['data']));
    }
}
