<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Steps for drawings.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qtype_sketch extends behat_base {
    /**
     * A click of the mouse on a place of a drawing, counted from its middle.
     *
     * @When I click :x right and :y below the middle of drawing :number
     * @param int $x Pixels to the right.
     * @param int $y Pixels down.
     * @param int $number Number of the drawing on the page.
     */
    public function i_click_on_the_drawing(int $x, int $y, int $number): void {
        $this->execute_script("document.querySelectorAll('.qtype-sketch [data-region=viewport]')[{$number} - 1]"
            . ".scrollIntoView({block: 'center', behavior: 'instant'})");
        $driver = $this->getSession()->getDriver()->getWebDriver();
        $drawings = $driver->findElements(\Facebook\WebDriver\WebDriverBy::cssSelector('.qtype-sketch [data-region=viewport]'));
        $driver->action()->moveToElement($drawings[$number - 1], $x, $y)->click()->perform();
        $this->wait_for_pending_js();
    }
}
