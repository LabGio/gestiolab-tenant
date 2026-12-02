<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\WorkOrder;
use App\Models\Worker;
use App\Support\TenantTransitionLock;
use Illuminate\Database\Seeder;

class TicketWorkOrderDemoSeeder extends Seeder
{
    public function run(): void
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();
        $customers = Customer::query()->orderBy('id')->take(3)->get();
        $workers = Worker::query()
            ->whereIn('email', [
                'operaio1@gestiolab.test',
                'operaio2@gestiolab.test',
                'operaio3@gestiolab.test',
            ])
            ->orderBy('email')
            ->get();

        if ($customers->isEmpty() || $workers->isEmpty()) {
            return;
        }

        $definitions = [
            [
                'title' => 'Installazione postazione operativa',
                'description' => 'Installare e configurare la nuova postazione presso il cliente.',
                'ticket_status' => 'in_progress',
                'work_order_status' => WorkOrder::STATUS_IN_PROGRESS,
                'job_description' => 'Installazione PC, collegamento rete e configurazione stampante.',
                'customer_notes' => "Contattare il referente prima dell'arrivo.",
                'internal_notes' => 'Portare adattatore USB-C e cavo di rete da 5 metri.',
                'scheduled_at' => now()->setTime(9, 0),
                'started_at' => now()->setTime(9, 15),
                'completed_at' => null,
            ],
            [
                'title' => 'Manutenzione programmata rete',
                'description' => 'Verifica cablaggio, access point e backup della configurazione di rete.',
                'ticket_status' => 'open',
                'work_order_status' => WorkOrder::STATUS_OPEN,
                'job_description' => "Manutenzione programmata dell'infrastruttura di rete.",
                'customer_notes' => "L'intervento deve essere svolto dopo le ore 14:00.",
                'internal_notes' => 'Verificare disponibilità firmware aggiornato per gli access point.',
                'scheduled_at' => now()->addDay()->setTime(14, 0),
                'started_at' => null,
                'completed_at' => null,
            ],
            [
                'title' => 'Verifica sostituzione materiale',
                'description' => 'Controllo finale del materiale sostituito e consegna documentazione.',
                'ticket_status' => 'closed',
                'work_order_status' => WorkOrder::STATUS_COMPLETED,
                'job_description' => 'Verifica materiale consegnato e test funzionale finale.',
                'customer_notes' => 'Richiedere conferma della consegna al responsabile di sede.',
                'internal_notes' => 'Documentare eventuali anomalie residue nel rapporto di intervento.',
                'scheduled_at' => now()->subDay()->setTime(10, 0),
                'started_at' => now()->subDay()->setTime(10, 10),
                'completed_at' => now()->subDay()->setTime(11, 30),
            ],
        ];

        foreach ($definitions as $index => $definition) {
            $customer = $customers[$index % $customers->count()];
            $worker = $workers[$index % $workers->count()];

            $ticket = Ticket::query()->updateOrCreate(
                [
                    'customer_id' => $customer->id,
                    'title' => $definition['title'],
                ],
                [
                    'description' => $definition['description'],
                    'status' => $definition['ticket_status'],
                    'worked_minutes' => 0,
                    'extra_minutes' => 0,
                ],
            );

            $workOrder = WorkOrder::query()->updateOrCreate(
                [
                    'work_orderable_type' => Ticket::class,
                    'work_orderable_id' => $ticket->id,
                ],
                [
                    'status' => $definition['work_order_status'],
                    'job_description' => $definition['job_description'],
                    'customer_notes' => $definition['customer_notes'],
                    'internal_notes' => $definition['internal_notes'],
                    'scheduled_at' => $definition['scheduled_at'],
                    'started_at' => $definition['started_at'],
                    'completed_at' => $definition['completed_at'],
                ],
            );

            $workOrder->workers()->sync([$worker->id]);
        }
    }
}
