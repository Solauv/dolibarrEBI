<?php
/* Copyright (C) 2026		Solauv
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */


/**
 *      \file       test/phpunit/FormCategoryTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/html.formcategory.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

/**
 * Helper class: actions class of a module using the hook printCategoryFilter.
 */
class FormCategoryTestFilterActions
{
	/**
	 * @var string	Output returned to the hook manager
	 */
	public $resprints = '';

	/**
	 * @var array<string,mixed>	Results returned to the hook manager
	 */
	public $results = array();

	/**
	 * @var int	Value returned by the hook
	 */
	public $answer = 0;

	/**
	 * @var array<string,mixed>	Parameters received by the hook
	 */
	public $received = array();

	/**
	 * Hook printCategoryFilter
	 *
	 * @param	array<string,mixed>	$parameters		Hook parameters
	 * @param	FormCategory		$object			Object FormCategory
	 * @param	string				$action			Action code
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									Value of $this->answer
	 */
	public function printCategoryFilter($parameters, &$object, &$action, $hookmanager)
	{
		$this->received = $parameters;
		$this->resprints = '<div class="divsearchfield formcategorytestfilter">'.$parameters['type'].'</div>';
		return $this->answer;
	}
}


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class FormCategoryTest extends CommonClassTest
{
	/**
	 * testGetFilterBoxHook
	 *
	 * A module using the hook printCategoryFilter can keep the filter on categories of a list, or replace it.
	 *
	 * @return void
	 */
	public function testGetFilterBoxHook()
	{
		global $conf,$user,$langs,$db,$hookmanager;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$savhookmanager = $hookmanager;
		$hook = new FormCategoryTestFilterActions();
		$hookmanager = new HookManager($db);
		$hookmanager->contextarray = array('formcategorytestlist');
		$hookmanager->hooks['formcategorytestlist']['mytestmodule'] = $hook;
		$hookmanager->hooksSorted['formcategorytestlist']['50:mytestmodule'] = $hook;

		$formcategory = new FormCategory($db);

		$hook->answer = 0;
		$out = $formcategory->getFilterBox(Categorie::TYPE_PRODUCT, array(5), 'minwidth300', 1);
		$this->assertStringContainsString('name="search_category_product_list[]"', $out, 'Hook returns 0: standard filter');
		$this->assertStringNotContainsString('formcategorytestfilter', $out);
		$this->assertEquals(Categorie::TYPE_PRODUCT, $hook->received['type']);
		$this->assertEquals(array(5), $hook->received['preselected']);
		$this->assertEquals(1, $hook->received['searchCategoryProductOperator']);
		$this->assertEquals(1, $hook->received['multiselect']);

		$hook->answer = 1;
		$out = $formcategory->getFilterBox(Categorie::TYPE_PRODUCT, array(5), 'minwidth300', 1);
		$this->assertEquals('<div class="divsearchfield formcategorytestfilter">product</div>', $out, 'Hook returns 1: filter of the hook');

		$hookmanager = $savhookmanager;
	}
}
