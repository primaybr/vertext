# ERP HR

Employees with their contracts, attendance, and leave. It needs only [ERP Core](core.md), not accounting. Install
it from Admin > Module Manager; it appears under **ERP > HR**.

## First steps

1. Under **HR Setup**, set the usual working days, add your departments, and enter the public holidays of the year.
   No holidays are preset, because many are fixed anew each year.
2. Check the leave types. Annual leave starts with 12 days per year, sick and unpaid leave without a limit. Whether
   that fits your contracts and the law is for you to decide.
3. Add employees under **Employees**, then a contract on the page of each.
4. To let people clock in and ask for leave themselves, choose their **User account** on the employee and give their
   role the permission `erp.hr.self`. The [ready-made ERP roles](overview.md#roles) have it.

**Back up the encryption key** before you enter private data. See [below](#private-data).

## Employees

Everybody gets a number, such as E0001; change the pattern under Company > Document Numbers. Somebody who works on
other days than the rest gets **Working days** of their own.

When somebody leaves, enter the **Last Day**. The contract ends with it and the employee moves to the filter **Left**.
The user account stays active; switch it off under Users. Only an employee without contracts, attendance and leave can
be deleted.

### Contracts

An employee has one contract at a time. Add a new one for each new salary or term: it ends the current one on the day
before, so you can always see what applied when. **Contract ends soon** lists everybody whose last contract ends within
30 days.

### Private data

Birth date, address, national ID, tax number, emergency contact and bank account are behind the button **Private
Data**, which needs the permission `erp.hr.private`. Each time somebody opens it, the audit log records it.

National ID, tax number and account number are encrypted in the database. The key is in `Storage/encryption.key`, which
is made when the first value is saved. **Without this file the values cannot be read any more.** Keep a copy away from
the database backup, and copy it along when you move the site. A backup contains it only with `--include-secrets`.

If the `Storage` folder does not survive an update, as in many containers, set the environment variable
`ENCRYPTION_KEY` (at least 32 random characters) before you enter anything. It takes the place of the file.

## Paid time

When [ERP Payroll](payroll.md) books a month, the days it counted are locked: attendance, leave, contracts and last days
in that time can no longer change. Cancelling leave that is partly paid keeps the paid days and cancels the rest.
Correct small differences in the next payroll.

## Attendance

**Attendance** shows one day. Enter times per employee, or press **Fill In the Rest** to enter the same for everybody
who works on that day and has neither a record nor leave. Without times, somebody counts as present but has no hours.
An end before the start means the next day.

With **My Time**, employees clock in and out themselves. One record per day is kept, so a second shift on the same day
has to be added by HR. Somebody who forgets to clock out can start a new day after 16 hours; HR corrects the old one.

**By Month** adds up working days, presence, absence, leave and hours, and can be exported. "No record" counts working
days so far with neither attendance nor leave.

## Leave

Employees ask under **My Time**; HR enters leave for others under **Leave > Add Leave**. Days off and holidays in
between are not counted. Whoever has `erp.hr.leave_approve` and `erp.view` decides under **Company > Approvals**. A type can be set to need
no approval.

Nobody approves what they asked for themselves, unless the rule under Approvals allows it.

- Requests count against the quota at once, so the same days cannot be asked for twice.
- Everybody gets the full quota each calendar year. Use **Change Quota** on the employee for somebody who starts during
  the year, or for days carried over.
- Leave of a type with a quota cannot run over the end of the year. Enter each year on its own.
- Leave keeps its number of days when holidays or working days change later. Cancel it and enter it again if needed.
- Employees can cancel their own leave until it starts; after that, HR does.

Not available: shift plans, overtime rules, approval by the direct manager, leave in calendar days, and files such as
scanned contracts.

## Permissions

| Permission | Allows |
|------------|--------|
| `erp.hr.view` | See employees, contracts without salary, attendance and leave with its reasons |
| `erp.hr.manage` | Add, change and delete employees and contracts |
| `erp.hr.private` | See and change private data |
| `erp.hr.salary` | See salaries, and with `erp.hr.manage` change them |
| `erp.hr.attendance` | Enter and correct attendance |
| `erp.hr.leave` | Enter and cancel leave for everyone, change quotas |
| `erp.hr.leave_approve` | Approve or reject leave |
| `erp.hr.self` | My Time: clock in and out, ask for leave for oneself |
| `erp.hr.settings` | HR Setup |

## Uninstalling

Once there are contracts, attendance or leave, the module refuses to be uninstalled. Disable it instead.

---

## For module authors

- `Attendance::summary($db, $from, $to)` adds up a range of days per employee: presence, absence, paid and unpaid leave, minutes.
- `Employees::openPrivate($row)` decrypts the private columns. A value is null when this site does not have the key.
- `Employees`, `Contracts`, `Attendance` and `Leaves` in `App\Modules\ErpHr` do all the work inside `Tx::run()` and lock
  the employee first; the controllers only read the forms.
