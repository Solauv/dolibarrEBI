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
 *      \file       test/phpunit/FactureStatsTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/facture/class/facturestats.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class FactureStatsTest extends CommonClassTest
{
	/**
	 * testGetAllByYearWithFiscalYear
	 *
	 * getAllByYear() groups the invoices by calendar year. getAllByYear(4) groups them by fiscal year starting in April,
	 * the key being the year of the start of the fiscal year.
	 *
	 * @return void
	 */
	public function testGetAllByYearWithFiscalYear()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$soc = new Societe($db);
		$soc->name = 'FactureStatsTest Unittest';
		$soc->client = 1;
		$soc->code_client = -1;
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, $soc->errorsToString());

		// Invoices of 15 February 2024, 10 May 2024, 20 March 2025 and 2 April 2025
		$invoices = array(array(2024, 2, 15, 100), array(2024, 5, 10, 200), array(2025, 3, 20, 300), array(2025, 4, 2, 400));
		foreach ($invoices as $key => $invoice) {
			$dateinvoice = dol_mktime(12, 0, 0, $invoice[1], $invoice[2], $invoice[0]);
			$sql = "INSERT INTO ".$db->prefix()."facture (ref, entity, fk_soc, datec, datef, fk_statut, type, total_ht, total_tva, total_ttc, fk_user_author)";
			$sql .= " VALUES ('FACTURESTATSTEST".((int) $key)."', ".((int) $conf->entity).", ".((int) $socid).", '".$db->idate($dateinvoice)."', '".$db->idate($dateinvoice)."',";
			$sql .= " 1, 0, ".((float) $invoice[3]).", 0, ".((float) $invoice[3]).", ".((int) $user->id).")";
			$resql = $db->query($sql);
			$this->assertNotFalse($resql, (string) $db->lasterror());
		}

		$stats = new FactureStats($db, $socid, 'customer');

		$result = array();
		foreach ($stats->getAllByYear() as $val) {
			$result[$val['year']] = $val['nb'].'/'.$val['total'];
		}
		$this->assertEquals(array('2025' => '2/700', '2024' => '2/300'), $result, 'Without start month, invoices are grouped by calendar year');

		$result = array();
		$resultfiscal = $stats->getAllByYear(4);
		foreach ($resultfiscal as $val) {
			$result[$val['year']] = $val['nb'].'/'.$val['total'];
		}
		$this->assertEquals(array('2025' => '1/400', '2024' => '2/500', '2023' => '1/100'), $result, 'With start month 4, invoices are grouped from April to March');
		$this->assertEquals(-20, round($resultfiscal[0]['total_diff']), 'The variation is computed against the previous fiscal year');

		$db->query("DELETE FROM ".$db->prefix()."facture WHERE fk_soc = ".((int) $socid));
		$soc->delete($socid, $user);
	}
}
