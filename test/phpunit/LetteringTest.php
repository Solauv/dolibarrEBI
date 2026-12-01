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
 *      \file       test/phpunit/LetteringTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/lettering.class.php';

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
class LetteringTest extends CommonClassTest
{
	/**
	 * testGetLinkedLines
	 *
	 * An invoice paid by a bank line: getLinkedLines() returns one group with all the lines of the piece of the invoice
	 * and of the piece of the bank line (also a line of the piece without source document), filtered on the subledger account.
	 *
	 * @return void
	 */
	public function testGetLinkedLines()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$soc = new Societe($db);
		$soc->name = 'LetteringTest Unittest';
		$soc->client = 1;
		$soc->code_client = -1;
		$socid = $soc->create($user);
		$this->assertGreaterThan(0, $socid, $soc->errorsToString());

		$now = dol_now();
		$sql = "INSERT INTO ".$db->prefix()."facture (ref, entity, fk_soc, datec, datef, fk_statut, type, total_ht, total_tva, total_ttc, fk_user_author)";
		$sql .= " VALUES ('LETTERINGTEST', ".((int) $conf->entity).", ".((int) $socid).", '".$db->idate($now)."', '".$db->idate($now)."', 1, 0, 100, 0, 100, ".((int) $user->id).")";
		$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
		$invoiceid = $db->last_insert_id($db->prefix()."facture");

		$sql = "INSERT INTO ".$db->prefix()."bank (datec, datev, dateo, amount, label, fk_account, fk_type)";
		$sql .= " VALUES ('".$db->idate($now)."', '".$db->idate($now)."', '".$db->idate($now)."', 100, 'LetteringTest', 1, 'VIR')";
		$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
		$bankid = $db->last_insert_id($db->prefix()."bank");

		$sql = "INSERT INTO ".$db->prefix()."paiement (ref, entity, datec, datep, amount, fk_paiement, fk_bank, statut)";
		$sql .= " VALUES ('LETTERINGTEST', ".((int) $conf->entity).", '".$db->idate($now)."', '".$db->idate($now)."', 100, 2, ".((int) $bankid).", 1)";
		$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
		$paymentid = $db->last_insert_id($db->prefix()."paiement");

		$sql = "INSERT INTO ".$db->prefix()."paiement_facture (fk_paiement, fk_facture, amount) VALUES (".((int) $paymentid).", ".((int) $invoiceid).", 100)";
		$this->assertNotFalse($db->query($sql), (string) $db->lasterror());

		// Piece of the invoice: line of the customer, line of the sale, and a line without source document on the customer.
		// Piece of the bank line: line of the bank and line of the customer.
		$lettering = new Lettering($db);
		$piecenuminvoice = $lettering->getNextNumMvt();
		$lines = array(
			array($piecenuminvoice, 'customer_invoice', $invoiceid, 'LTCUST', '411', 100, 0),
			array($piecenuminvoice, 'customer_invoice', $invoiceid, '', '706', 0, 100),
			array($piecenuminvoice, 'customer_invoice', 0, 'LTCUST', '411', 0, 0),
			array($piecenuminvoice + 1, 'bank', $bankid, '', '512', 100, 0),
			array($piecenuminvoice + 1, 'bank', $bankid, 'LTCUST', '411', 0, 100),
		);
		$lineids = array();
		foreach ($lines as $line) {
			$sql = "INSERT INTO ".$db->prefix()."accounting_bookkeeping (entity, piece_num, doc_date, doc_type, doc_ref, fk_doc, fk_docdet, subledger_account,";
			$sql .= " numero_compte, label_compte, debit, credit, fk_user_author, code_journal)";
			$sql .= " VALUES (".((int) $conf->entity).", ".((int) $line[0]).", '".$db->idate($now)."', '".$db->escape($line[1])."', 'LETTERINGTEST', ".((int) $line[2]).", 0,";
			$sql .= " '".$db->escape($line[3])."', '".$db->escape($line[4])."', 'LetteringTest', ".((float) $line[5]).", ".((float) $line[6]).", ".((int) $user->id).", 'LT')";
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			$lineids[] = $db->last_insert_id($db->prefix()."accounting_bookkeeping");
		}

		$result = $lettering->getLinkedLines(array($lineids[0]));
		$this->assertIsArray($result, implode(',', $lettering->errors));
		$this->assertCount(1, $result, 'One group for the invoice and its payment');
		$foundids = array_keys($result[0]);
		sort($foundids);
		$this->assertEquals(array($lineids[0], $lineids[2], $lineids[4]), $foundids, 'Lines with a subledger account of the two pieces, also the line without source document');

		$result = $lettering->getLinkedLines(array($lineids[0]), false);
		$this->assertIsArray($result, implode(',', $lettering->errors));
		$foundids = array_keys($result[0]);
		sort($foundids);
		$this->assertEquals($lineids, $foundids, 'All the lines of the two pieces');

		$db->query("DELETE FROM ".$db->prefix()."accounting_bookkeeping WHERE code_journal = 'LT' AND doc_ref = 'LETTERINGTEST'");
		$db->query("DELETE FROM ".$db->prefix()."paiement_facture WHERE fk_paiement = ".((int) $paymentid));
		$db->query("DELETE FROM ".$db->prefix()."paiement WHERE rowid = ".((int) $paymentid));
		$db->query("DELETE FROM ".$db->prefix()."bank WHERE rowid = ".((int) $bankid));
		$db->query("DELETE FROM ".$db->prefix()."facture WHERE rowid = ".((int) $invoiceid));
		$soc->delete($socid, $user);
	}
}
