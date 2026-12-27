<?php

namespace App\Http\Controllers;

use App\Mail\CustomerStatement;
use App\Models\Customer;
use App\Support\Statement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;

class CustomerStatementController extends Controller
{
    public function show(Customer $customer): Response
    {
        return Statement::for($customer)->pdf()->stream("statement-{$customer->id}.pdf");
    }

    public function email(Customer $customer): RedirectResponse
    {
        if (blank($customer->email)) {
            return back()->withErrors(['customer' => 'This customer has no email address on record.']);
        }

        if (Statement::for($customer)->invoices->isEmpty()) {
            return back()->withErrors(['customer' => 'This customer owes nothing, so there is no statement to send.']);
        }

        Mail::to($customer->email)->send(new CustomerStatement($customer));

        return back()->with('status', "Statement sent to {$customer->email}.");
    }
}
