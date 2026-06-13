<?php

namespace VersoBit\ResourceTickets;

use XF\AddOn\AbstractSetup;
use XF\Db\Schema\Alter;

class Setup extends AbstractSetup
{
	public function install(array $stepParams = [])
	{
	    $this->ensureResourceTicketColumn();
	}

	public function upgrade(array $stepParams = [])
	{
        $this->upgrade10000019Step1($stepParams);
	}

    public function upgrade10000019Step1(array $stepParams = [])
    {
        $this->ensureResourceTicketColumn();
    }

	public function uninstall(array $stepParams = [])
	{
        $sm = $this->schemaManager();

        if ($sm->columnExists('xf_rm_resource', 'ticket_id'))
        {
	        $sm->alterTable('xf_rm_resource', function(Alter $table)
            {
                $table->dropColumns('ticket_id');
            });
        }
	}

    protected function ensureResourceTicketColumn(): void
    {
        $sm = $this->schemaManager();

        if (!$sm->columnExists('xf_rm_resource', 'ticket_id'))
        {
	        $sm->alterTable('xf_rm_resource', function(Alter $table)
            {
                $table->addColumn('ticket_id', 'int')
                    ->setDefault(0)
                    ->comment('Points to an automatically-created ticket for the resource');
            });
        }
        else
        {
            $sm->alterTable('xf_rm_resource', function(Alter $table)
            {
                $table->changeColumn('ticket_id', 'int')
                    ->setDefault(0)
                    ->comment('Points to an automatically-created ticket for the resource');
            });
        }

        if (!$this->resourceTicketIndexExists())
        {
            $sm->alterTable('xf_rm_resource', function(Alter $table)
            {
                $table->addKey('ticket_id');
            });
        }
    }

    protected function resourceTicketIndexExists(): bool
    {
        $indexes = $this->schemaManager()->getTableIndexDefinitions('xf_rm_resource');

        return isset($indexes['ticket_id']);
    }
}
