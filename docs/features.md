# Features

Everything the system does, by area. Back to the [README](../README.md).

## At the front desk and in the workshop

- **Today page.** What is waiting on someone: late jobs, vehicles ready for
  collection, estimates without an answer, overdue invoices, low stock, open
  complaints.
- **Workshop board.** Every vehicle in the garage, grouped by stage from
  checked in to ready for pickup. Drag a job to move it.
- **Job cards.** The customer's complaint, the diagnosis, odometer, promised
  time and technician, with a history of every change and note.
- **Check-in report.** Fuel level, existing damage marked on a diagram,
  photos and the customer's signature.
- **Inspections and quality check.** Technicians rate each point of the
  garage's checklist, with notes and photos. A final checklist must pass
  before a job can be marked ready, unless the owner turns that rule off.
- **Time clock.** Technicians start and stop a clock on each job, and the job
  card shows time worked against hours sold.
- **Appointments.** Book a vehicle in; the customer gets a confirmation and a
  reminder the day before. On the day the booking becomes a job card.

## Estimates, invoices and money

- **Estimates.** Price labour and parts, then email the estimate. The customer
  opens a link, with no account, and approves or declines each line. Each
  version sent is kept, with a validity date and a proforma invoice.
- **Price list, packages and contracts.** Common jobs with a labour price,
  hours and the parts they use. A package sells several for one price. A
  maintenance contract is paid once and covers a set number of visits.
- **Invoices and payments.** Bill the approved lines with discount and tax.
  Take deposits and part-payments, issue credit notes, email the PDF, and
  chase overdue invoices by hand or on a schedule.
- **Insurance claims.** The insurer is billed for the work less the excess and
  the owner for the excess, as two linked invoices. A claim records its
  assessor, its stage and the amount authorised.
- **Warranty.** Services and parts carry a guarantee period. Work that comes
  back is checked in against the original invoice, with its cause and any
  claim on the supplier.
- **Expenses and petty cash.** Costs by category with a receipt attached, and
  a cash book with a running balance.
- **Reports.** Sales, cost and profit for any period, profit by job and by
  service, technician output, turnaround times, money owed, and a tax report.
  Everything exports as CSV for an accountant.

## Customers

- **Customers and vehicles.** Search by name, phone or registration. Each
  vehicle keeps its service history.
- **Fleets.** Company accounts with payment terms, a credit limit, an account
  discount and order numbers. Vehicles carry a unit number and driver, and
  each fleet has an overview of spend by vehicle.
- **Complaints.** Recorded against a customer and closed with what was done.
- **Service reminders.** Each delivered vehicle gets a next-service date, and
  its owner is emailed as it approaches.

## What customers see

- **Online booking.** A public page where customers ask for a time. Nothing
  is booked until the front desk accepts.
- **Estimate and invoice pages.** Opened from a link, with online card payment
  when Stripe is set up.
- **Customer portal.** Customers sign in with a one-time link, with no
  password, to see their vehicles, jobs, estimates and invoices, ask for an
  appointment and send a complaint.
- **Text updates.** SMS or WhatsApp when a vehicle is checked in, when the
  estimate is ready and when it is ready for pickup.

## Parts and purchasing

- **Parts and stock.** A catalogue with quantity on hand, cost and selling
  price, manufacturer numbers and barcode labels. Every movement is kept, low
  stock is flagged, and a stock count page checks the shelf against the
  records.
- **Purchasing.** Raise purchase orders, record deliveries against them, pay
  supplier bills in full or in parts, and send parts back.

## Running the workshop

- **Planner and bays.** Jobs and appointments are planned into a bay for a
  start time and a number of hours. The planner shows how full each day is
  against the hours the technicians can work.
- **Technicians.** Skills, attendance, weekly timesheets, and a comparison of
  hours at work, hours on jobs and hours billed. Optional commission on
  labour.
- **Equipment.** Lifts and tools with their service and calibration dates.

## For the owner

- **Settings for any country.** Name, logo, currency, time zone, tax name and
  rate, whether prices include tax, and the wording on invoices.
- **Staff roles.**

  | Role            | Can do                                                         |
  |-----------------|----------------------------------------------------------------|
  | Owner           | Everything, plus reports, staff, settings, cancelling invoices |
  | Service advisor | Customers, job cards, estimates, invoices, parts and stock     |
  | Technician      | See the board; move, annotate and take parts for their jobs    |
  | Parts and stock | Parts, stock counts, orders, deliveries and suppliers only     |

  The owner can also let a service advisor see reports.
- **Audit log.** Who added, changed or removed payments, invoices, prices,
  customers, staff and settings, with the values before and after.
- **Two-step sign-in.** Any member of staff can protect their account with a
  code from an authenticator app.
- **Backups.** The database and uploaded files are backed up every night.
- **Assistant.** Optional. Suggests work for a complaint, explains an estimate
  in plain words and drafts replies to complaints, using an AI provider of
  your choice. Staff approve everything it writes.

