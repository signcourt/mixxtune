<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/* W279 MIXXTUNE_PAYOUT_DESK: the owner's e-mail when a withdrawal has been paid - amount, bank reference, date */
class WithdrawalPaidMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /** @param array<int, array{0:string,1:string}> $rows label => value */
    public function __construct(
        public string $name,
        public string $number,
        public array $rows,
        public ?string $url = null
    ) {
    }

    public function build()
    {
        $app = e(config('app.name'));
        $lines = '';
        foreach ($this->rows as [$label, $value]) {
            $lines .= '<tr><td style="padding:6px 16px 6px 0;color:#666">'.e($label).'</td><td style="padding:6px 0;font-weight:600">'.e($value).'</td></tr>';
        }
        $link = $this->url ? '<p><a href="'.e($this->url).'">See it in your panel</a></p>' : '';

        return $this
            ->subject($app.': payout sent - '.$this->number)
            ->html(
                '<p>Hello '.e($this->name).',</p>'
                .'<p>Your withdrawal <strong>'.e($this->number).'</strong> has been paid to your bank account.</p>'
                .'<table style="border-collapse:collapse;font-size:14px">'.$lines.'</table>'
                .'<p>The money usually shows in the account within a few hours; with some banks it can take until the next working day.</p>'
                .$link
                .'<p style="color:#666;font-size:12px">This is an automatic message from '.$app.'. If you did not ask for this withdrawal, reply to this e-mail at once.</p>'
            );
    }
}
