# ERP Payroll

Monthly salaries from contracts, attendance and leave, with allowances, social security, income tax, approval,
payslips and bookings. It needs [ERP Core](core.md), [ERP Accounting](accounting.md) and [ERP HR](hr.md). Install it
from Admin > Module Manager; it appears under **ERP > Payroll**.

**Have somebody who knows payroll check your setup and the first payslips before you pay by them.** The figures of the
Indonesian preset were compared with the sources named next to each, but not reviewed by a practitioner, and laws
change.

## First steps

1. Under **Payroll Setup**, press **Fill In Rates** for the Indonesian social security and income tax tables, or enter
   your own. Choose the risk class for work accidents that BPJS Ketenagakerjaan gave your company.
2. Add your allowances and regular deductions as **Pay components**. Overtime, bonus, holiday allowance and correction
   are there from the start.
3. Under Accounting > Accounts > **Default Accounts**, check salaries, social security, net pay and tax. The templates fill
   them in. If you loaded your chart before this module existed, choose them yourself.
4. Under **Pay Data**, enter the tax status of each employee, then allowances and deductions. Salaries come from the
   contracts in HR.
5. If you start during the year, also enter the **net income earlier this year** and the tax withheld from it.
   Otherwise the settlement in December only knows part of the year and comes out too low.

## A monthly payroll

1. **New Payroll** suggests the next month. The salary is for the whole calendar month. Attendance and unpaid leave are
   taken from the days you count, which can end earlier, for example on the 25th; the next payroll continues there.
2. Look at **Check this first** and at each payslip. **Recalculate** after changing anything in HR or Pay Data.
3. Use **Add** for what applies only this time, such as overtime. With a minus it takes something back.
4. **Submit.** Whoever has `erp.payroll.approve` and `erp.view` decides under **Company > Approvals**, by default not the
   person who submitted it. If anything has changed since, it cannot be approved and has to be calculated again.
5. Approving gives it a number and books it. Download **Bank Transfers** for your bank, pay, then press **Enter Payment**.
   The site does not send any money.

An **extra payment** is a payroll with only what you add to it, such as a holiday allowance or a bonus. It is taxed
together with everything else paid in the same month.

One payroll is prepared at a time, and months follow each other.

### Corrections

Once a payroll is booked, its days are locked in HR: attendance, leave, contracts and last days of that time cannot
change any more. Put a small difference into the next payroll with the component **Correction**. To start over, reverse
the payment, then the payroll. Only the latest payroll can be reversed.

## How it is calculated

| Part | Rule |
|------|------|
| Monthly salary | Salary x working days under contract / working days of the month. Holidays count as paid |
| Unpaid days | Absence and unpaid leave, at one working day of the monthly salary each |
| Days without a record | Paid as if worked, with a note above the payslips |
| Wage per day | Days at work and on paid leave |
| Wage per hour | Recorded hours, without paid leave |
| Component "the same every month" | In full, also in part of a month |
| Component "per month, less for ..." | Reduced for part of a month and for unpaid days |
| Component "per day at work" | Amount x days at work |
| Social security | Percentages of the full monthly wage and the components that count for it, between the lowest and highest wage; monthly payrolls only |

### Income tax (Indonesia, PPh 21)

- Each month a flat rate is taken from the taxable pay, by the category of the tax status (PP 58/2023). What the
  company pays for work accidents, death and health insurance counts as pay.
- In December, or in the last month of work, the tax of the whole year is worked out: income less 5% job expenses (at
  most 500,000 per month), pension contributions and the tax-free income, by the yearly brackets. What was withheld
  before is taken off, and too much is paid back with the salary.
- Contracts of casual workers use the monthly rate only, interns the yearly brackets on each month's pay. Choose
  something else per employee under **How it is taxed** where that is wrong.

The page of each payslip shows the steps.

### Sources of the preset

Checked on 2026-12-25. The setup page shows the source next to each rate. Two of them deserve a second look:

- The highest wage for the pension scheme from March 2026 (11,086,300) comes from a press report about the letter of
  BPJS Ketenagakerjaan, not from the letter itself.
- The highest wage for health insurance (12,000,000) is from Perpres 64/2020. Perpres 59/2024 could not be read in full.

BPJS Kesehatan is counted on at least the local minimum wage. Enter that as the lowest wage if it matters for you.
When a rate changes, add a new one with its first day instead of changing the old one.

## Bookings

| Event | Debit | Credit |
|-------|-------|--------|
| Approval | Salaries, or the component's account; social security paid by the company | Net pay owed, tax withheld, social security owed, accounts of deductions |
| Payment | Net pay owed | Cash or bank |

Pay the tax and social security with a journal of their own in Accounting.

## Not available

- Pay stated after tax (gross-up); tax for people who live abroad (PPh 26); severance and pension payouts; pay for former
  employees after their last month.
- Overtime is not worked out from the hours; enter the amount.
- All salaries of a payroll are entered as paid at once.
- Tax forms such as 1721-A1, and files for Coretax or BPJS. The CSV of each payroll has the figures.
- The higher rate for people without a tax number.
- The pension scheme does not stop by itself at its age limit. Untick it for the employee under **Social security**.

## Permissions

| Permission | Allows |
|------------|--------|
| `erp.payroll.view` | See everybody's salary, pay data and payslips |
| `erp.payroll.manage` | Change pay data and prepare payrolls |
| `erp.payroll.approve` | Approve payrolls, which books them, and reverse them |
| `erp.payroll.pay` | Enter and reverse salary payments; with `erp.hr.private` also download the bank transfers |
| `erp.payroll.self` | My Payslips: one's own booked payslips |
| `erp.payroll.settings` | Payroll Setup |

Downloading payrolls and bank transfers is recorded in the audit log.

## Uninstalling

Once a payroll has been booked, the module refuses to be uninstalled. Disable it instead.

---

## For module authors

- `Runs` in `App\Modules\ErpPayroll` changes payrolls inside `Tx::run()`; `Payslips::build()` only calculates.
- `WageTax` is pure and takes the table as an argument. The tests hold the worked examples of PMK 168/2023.
- Presets are files in `App/Modules/ErpPayroll/Presets/`. Give each rate its source.
- `Employees::close()` locks an employee's paid time in HR. `Employees::assertUnpaid()` checks it.
