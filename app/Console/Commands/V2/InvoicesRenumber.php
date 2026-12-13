<?php

namespace App\Console\Commands\V2;

use App\Services\V2\InvoiceNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * W287: gives every existing invoice a number in its owner's own series (AB123-2627-001),
 * oldest first, per owner and financial year. Without --apply it only shows what it would do.
 * The old number of every changed invoice is kept in invoice_renumbers; --undo puts them back.
 * No invoice is deleted and no amount is touched.
 */
class InvoicesRenumber extends Command
{
    protected $signature = 'invoices:renumber {--apply : write the new numbers (otherwise only show)} {--undo : put the old numbers back}';

    protected $description = 'Renumber existing invoices into one series per owner and financial year';

    public function handle(): int
    {
        if ($this->option('undo')) {
            $n = 0;
            DB::transaction(function () use (&$n) {
                foreach (DB::table('invoice_renumbers')->whereNull('undone_at')->orderByDesc('id')->get() as $r) {
                    if (DB::table('invoices')->where('id', $r->invoice_id)->where('invoice_number', $r->new_number)->update(['invoice_number' => $r->old_number])) {
                        $n++;
                    }
                    DB::table('invoice_renumbers')->where('id', $r->id)->update(['undone_at' => now(), 'updated_at' => now()]);
                }
            });
            $this->line('RENUMBER UNDONE: '.$n.' invoices have their old number again');

            return self::SUCCESS;
        }

        $apply = (bool) $this->option('apply');
        $rows = DB::table('invoices')->orderBy('user_id')->orderBy('invoice_date')->orderBy('id')->get(['id', 'user_id', 'invoice_number', 'invoice_date', 'invoice_type']);
        $plan = [];
        $next = [];      // "user|fy" => next serial
        $prefix = [];    // user => prefix
        $skippedNoOwner = 0;
        $already = 0;
        foreach ($rows as $inv) {
            if (! $inv->user_id) {
                $skippedNoOwner++;

                continue;
            }
            $uid = (int) $inv->user_id;
            $fy = InvoiceNumber::fy($inv->invoice_date ? Carbon::parse($inv->invoice_date) : null);
            if (InvoiceNumber::isOwnerNumber((string) $inv->invoice_number, $uid)) {
                $already++;

                continue;
            }
            $prefix[$uid] ??= InvoiceNumber::ownerPrefix($uid);
            $key = $uid.'|'.$fy;
            $next[$key] ??= InvoiceNumber::highestFor($uid, $fy) + 1;
            do {
                $new = sprintf('%s-%s-%03d', $prefix[$uid], $fy, $next[$key]++);
            } while (DB::table('invoices')->where('invoice_number', $new)->exists());
            $plan[] = ['id' => (int) $inv->id, 'old' => (string) $inv->invoice_number, 'new' => $new, 'type' => (string) $inv->invoice_type];
        }

        $this->line(($apply ? 'RENUMBER' : 'RENUMBER (only shown, nothing written)').': invoices='.count($rows).' to_change='.count($plan).' already_in_owner_series='.$already.' without_owner='.$skippedNoOwner);
        foreach (array_slice($plan, 0, 12) as $p) {
            $this->line('   '.$p['old'].'  ->  '.$p['new'].'   ('.$p['type'].')');
        }
        if (count($plan) > 12) {
            $this->line('   ... and '.(count($plan) - 12).' more');
        }
        if (! $apply || $plan === []) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($plan) {
            foreach ($plan as $p) {
                DB::table('invoices')->where('id', $p['id'])->where('invoice_number', $p['old'])->update(['invoice_number' => $p['new']]);
                DB::table('invoice_renumbers')->insert(['invoice_id' => $p['id'], 'old_number' => $p['old'], 'new_number' => $p['new'], 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->line('RENUMBER WRITTEN: '.count($plan).' invoices (old numbers kept in invoice_renumbers)');

        return self::SUCCESS;
    }
}
