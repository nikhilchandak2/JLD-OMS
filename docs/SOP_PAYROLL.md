# SOP: Payroll

**JLD Minerals — Operations Management System**  
**Audience:** Accounts, Admin (Director)  
**Times:** Asia/Kolkata (IST)  
**State:** Rajasthan only in this version (professional tax and LWF are ₹0)

This SOP is the click-by-click operating procedure for payroll. It is not a developer spec.

Payroll is **per legal entity**. Always confirm the company in the header **before** you add an employee or process a month.

---

## 0. Golden rules (read first)

1. **Switch the company first.** The building icon in the header applies to Payroll the same way it applies to Orders. Employees, runs, and establishments belong to the selected entity.
2. **Proprietors and partners are not employees.** Mark them **Excluded owner**. They stay off headcount, PF, ESI, gratuity, and bonus.
3. **The three live companies already have a legal form and establishment type.** Jaichand Lal Daga is a commercial proprietorship, JLD Minerals Private Limited is a factory company, and J L daga Mines & Minerals is a mine partnership. PF, ESI and gratuity coverage then follow headcount and the dated rules.
4. **Every employee on a run needs a salary structure** dated on or before the last day of that month. Process fails if one is missing.
5. **Process, check payslips, then lock.** A locked run never recalculates, even if you later change DA, PF rates, or an employee’s salary.
6. **Re-process is allowed only while the run is Draft or Processed.** After Lock, start a conversation with Admin if something was wrong — do not expect an unlock button.
7. **Feed salary and attendance.** Enter days present and overtime hours on **Payroll → Attendance**. Loss-of-pay days, overtime pay, PF, ESI, DA, bonus and net pay are calculated. Blank attendance means a full month present and zero overtime.
8. **PF and ESI challans are still filed on the government portals.** The OMS calculates amounts and due dates (15th of the next month). It does not generate ECR files or pay the challan.
9. **Rajasthan professional tax and Labour Welfare Fund are ₹0.** If a payslip shows ₹0 with a “not levied” note, that is correct. Do not invent a slab.
10. **Mines do not get ESI unless you turn on the mine office override.** Mine workers are treated under employees’ compensation, not ESIC, unless the establishment is really an office/HQ you have opted in.

---

## 1. Who can use it

| Work | Who |
|------|-----|
| Open Payroll, see overview, employees, runs, payslips, and establishment | **admin**, **accounts** |
| Save establishment, add/edit employees, create/process/lock a run | **admin**, **accounts** |
| Change dated PF, ESI, gratuity, bonus and wage rules | **admin only**, on **Administration → Payroll rules** |

If **Payroll** is missing from the top menu, your role does not include it. Do not share logins.

---

## 2. Sign in and find Payroll

1. Open the OMS URL.
2. Enter **email** and **password** → **Sign In**.
3. Open **Payroll** in the top bar.
4. Open the **company switcher** (building icon, top right) and select the entity you are paying.

Suggested starting profiles (edit if the real licence is different):

| Company | Legal form | Establishment type |
|---------|------------|--------------------|
| Jaichand Lal Daga | Proprietorship | Commercial / office |
| JLD Minerals Private Limited | Company | Factory |
| J L daga Mines & Minerals | Partnership | Mine |

Payroll menu:

| Item | URL | Use |
|------|-----|-----|
| Overview | `/payroll` | This month’s run, headcount, due dates |
| Employees | `/payroll/employees` | Staff master and salary |
| Attendance | `/payroll/attendance` | Days present and OT hours |
| Monthly runs | `/payroll/runs` | Create, process, lock a month |
| Establishments | `/payroll/establishments` | Legal form, factory/mine, PF/ESI codes, DA |

---

## 3. First-time setup (do this once per company)

Do this **before** the first monthly run.

### 3.1 Open the establishment

1. Select the company in the header.
2. **Payroll → Establishments**.
3. Fill the form → **Save establishment**.
4. Repeat for each live company.

### 3.2 Legal form and establishment type

These two fields drive eligibility. Get them right.

**Legal form**

- **Proprietorship** — the proprietor is not on payroll as staff. Use Excluded owner if you must record the name.
- **Partnership** — partners are not employees. Same rule.
- **Company** — directors who are salaried employees can be Permanent or Fixed-term. A sleeping partner equivalent does not apply; if they are not drawing salary as staff, do not add them.

PF, ESI, and gratuity still apply to a proprietorship or partnership **if employee headcount (excluding owners) crosses the threshold**, or if you already registered.

**Establishment type**

- **Commercial / office** — shops/office. ESI from **10+** employees if registered or at the threshold.
- **Factory** — ESI from **10+**. Overtime hint is factory hours.
- **Mine** — ESI **off** by default. Overtime hint is underground/surface hours. Non-coal mines use **EPF** (not coal CMPF). Tick **Mine office ESI override** only for HQ/office staff you have put under ESIC.

### 3.3 Registration flags

Tick these to match the real EPFO / ESIC / gratuity position:

| Tick | Meaning |
|------|---------|
| **PF registered (once covered, stays covered)** | You already have a PF code, or you choose to contribute even below 20 staff. After a run with **20+** covered employees the app also ticks this for you. |
| **ESI registered** | You already have an ESI code, or you are in a notified area at 10+. |
| **Gratuity covered** | Payment of gratuity / SS Code applies. After a run with **10+** covered employees the app ticks this for you. |
| **Mine office ESI override** | Only for a **mine** establishment that should still deduct ESI (office/HQ). Leave off for pit/mine workers. |
| **Bonus annual only** | Bonus is **accrued** on the payslip but **not paid** in that month’s net. Untick if you pay a monthly bonus advance. |

Enter **PF establishment code** and **ESI code** when you have them. They are stored for reference; the run does not file the return.

### 3.4 DA policy

DA always sits inside **Code wages** (with Basic and retaining allowance).

| DA policy | What to fill |
|-----------|----------------|
| **Percent of basic** | **DA %** (for example 20). Each employee can still override DA on their salary structure. |
| **Fixed monthly amount** | **DA amount** in rupees. |
| **Rajasthan minimum-wage DA row** | Uses the dated minimum-wage figure for the industry. Set **Minimum-wage industry** to Commercial, Factory, or Mining / quarrying. |

If Basic+DA is below that industry floor, the run still processes, but the payslip shows a **minimum wage warning**. Fix the structure; do not ignore the warning.

### 3.5 Bonus %

Default **8.33**. The engine will not go below 8.33 or above **20**. Eligibility and calculation ceilings are the dated bonus rules (currently eligibility ₹21,000, calculation ceiling ₹7,000).

---

## 4. Employees

**Where:** **Payroll → Employees** (`/payroll/employees`).

Covered employees on Overview = active staff who are **not** excluded owners and who were in service during the month.

### 4.1 Add an employee

1. Confirm the company in the header.
2. **Add employee**.
3. Fill:
   - **Code** — unique per company (for example `E-001`).
   - **Name**, **Designation**.
   - **Employment type** — Permanent, Fixed-term, or Excluded owner.
   - **Join date**.
   - **UAN** / **ESIC no.** if you have them.
   - **Basic**, **HRA**, **Other allowances** (this creates the first salary structure from the join date).
   - Tick **PF on actuals** only if the person contributes on full wages above the PF ceiling.
   - Tick **PwD** if they are a person with disability (ESI wage ceiling ₹25,000 instead of ₹21,000).
4. **Save**.
5. Click **Open** on the row and complete UAN, PAN, conveyance, retaining allowance, and DA if needed.

Process will fail for that person if you skip the salary amounts and never add a structure on the detail page.

### 4.2 Employment type

| Type | Use when | Statutory effect |
|------|----------|------------------|
| **Permanent** | Regular staff | Gratuity **payout eligibility** after **5 years**. Monthly provision still accrues from coverage. |
| **Fixed-term** | Contract / FTE | Gratuity **payout eligibility** after **1 year** (Labour Code). |
| **Excluded owner** | Proprietor or partner | Not pulled into a run. Not in PF/ESI/gratuity headcount. |

### 4.3 Change salary (increment, DA, new HRA)

Salary is **dated**. The run uses the structure whose **Effective from** is on or before the **last day** of the payroll month.

1. Open the employee.
2. Under **Add / update salary structure**:
   - **Effective from** — first day the new numbers apply (for example `2026-10-01`).
   - **Basic**, **HRA**, **Conveyance**, **Retaining allowance**, **Other allowances**.
   - **DA** — leave **blank** to use the establishment DA policy. Type a rupee amount only to override that person.
3. **Save structure**.
4. Confirm the new row appears in the table.

Do **not** overwrite history by back-dating over a month that is already **locked**. For a locked month the old snapshot stays; the new structure applies from the next unlocked run.

### 4.4 Exit / inactive

1. Open the employee.
2. Set **Exit date** and/or **Status = Inactive**.
3. **Save employee**.

They are included in a month if they were still employed on any day of that month (join on or before month-end, exit blank or on/after month-start). After that they drop off.

---

## 5. Monthly payroll cycle

Typical calendar (Rajasthan, this module):

| When | What |
|------|------|
| Last working days of the month | Confirm OT hours, LOP days, joiners, exits, increments |
| 1st–10th of next month | Create run for **the month just closed**, process, check payslips, lock |
| By the **15th** of next month | Pay PF and ESI on the EPFO / ESIC portals using the run totals |

Overview shows those due dates as **PF: YYYY-MM-15** and **ESI: YYYY-MM-15** for the following month.

### 5.1 Create the run

1. Select the company.
2. **Payroll → Monthly runs** → **New run**.
3. Pick the **Month** (for example October 2026).
4. **Create**. You land on the run (status **Draft**).
5. One run per company per month. If you see “already exists”, open that row instead.

### 5.2 Enter attendance, then Process

1. Open **Payroll → Attendance**, pick the month, enter **days present** and **OT hours**, then **Save attendance**.
2. Create or open the run. Active employees are pulled in and amounts are calculated from salary, attendance and the current rules.
3. If attendance changes after Process, **Recalculate**. Status stays **Processed**.
4. Totals at the top: employees, gross, net pay, employer cost.

**LOP** prorates Basic, DA, HRA and other monthly earnings by paid days / calendar days.

If Process errors **No salary structure for [name] as of [date]**:

1. Open that employee.
2. Add a structure with **Effective from** on or before that date.
3. Return to the run and **Process** again.

### 5.3 Check before you lock

Open **Payslip** on each line (or at least every new joiner, every increment, and anyone with OT/LOP).

Check:

- Company name and **Company / Factory / Mine** label.
- Basic, DA, HRA, OT, bonus paid vs bonus accrual.
- **Code wages** (this is the figure PF, ESI, gratuity, and bonus use after the 50% rule).
- PF employee 12% (ceiling **₹25,000** from 17 Sep 2026).
- ESI 0.75% employee / 3.25% employer, or a clear reason it is off (mine, wages above ₹21,000, headcount).
- Professional tax **₹0** and LWF **₹0** with the Rajasthan notes.
- Net pay.

The bullet list at the bottom of the payslip is the **reason log**. If PF or ESI is zero, the reason must match what you expect.

**Print** uses the browser print dialog.

### 5.4 Lock

1. When figures are agreed, click **Lock**.
2. Confirm. Status becomes **Locked**. **Process** is disabled.
3. Employer cost on the run is what you need for books: net pay + employer PF (including EDLI and admin) + employer ESI + gratuity accrual + bonus accrual (if annual-only).

Do not lock until you have looked at payslips. There is no unlock in the product.

---

## 6. What the calculation is doing (so you can explain a payslip)

Rules follow the Labour Codes in force from **21 Nov 2025**, not the repealed standalone Acts. Dated rates are maintained by Admin.

### 6.1 Code wages (50% rule)

Wages for PF / ESI / gratuity / bonus / OT start as **Basic + DA + retaining allowance**.

HRA, conveyance, other allowances, overtime, and bonus are **excluded**. If those excluded items are more than **50% of total pay**, the excess is **added back** into Code wages. The payslip will say so.

### 6.2 PF (EPF / EPS / EDLI)

Applies if the establishment is **PF registered** or covered headcount is **20+**. Same for company, proprietorship, and partnership.

| Item | Current rule (from 17 Sep 2026) |
|------|----------------------------------|
| Employee | 12% of min(Code wages, **₹25,000**), or 12% of full Code wages if **PF on actuals** |
| Employer | 12% (EPS 8.33% still capped at the ceiling; rest to EPF) |
| EDLI + admin | 0.5% + 0.5% on capped wages |

Before 17 Sep 2026 the ceiling was ₹15,000. Historical months use that older row automatically.

### 6.3 ESI

| Situation | ESI |
|-----------|-----|
| Mine, override **off** | Off |
| Factory or commercial, 10+ or ESI-registered, Code wages ≤ ₹21,000 (₹25,000 if PwD) | On — 0.75% + 3.25% |
| Wages above the ceiling this month | Off this month |

### 6.4 Gratuity

Monthly provision = `(Code wages × 15 / 26) / 12`.

Shown on the payslip as accrual (not deducted from net). Payout eligibility: 5 years permanent, 1 year fixed-term. Applies at **10+** employees or if **Gratuity covered** is ticked.

### 6.5 Bonus

If Code wages are above the eligibility ceiling, bonus is ₹0. Otherwise **Bonus %** (8.33–20) on the **calculation ceiling** (default ₹7,000).

**Bonus annual only** ticked: amount is accrual only. Unticked: it is included in that month’s gross and net.

### 6.6 Overtime

Daily wage = Code wages / 26. Hourly = daily / 8. OT = hourly × **2** × hours entered.

### 6.7 Rajasthan PT and LWF

Always **₹0**, with an explicit note. Do not deduct a slab from another state.

---

## 7. Payroll rules (Admin)

**Where:** **Administration → Payroll rules** (`/admin/payroll-rules`).

Payroll screens do not show these rates. Accounts feed salary and attendance; the run uses the dated rule that covers the last day of the month.

Admin sees labelled fields for PF, ESI, gratuity, bonus, Code wages, overtime, professional tax, LWF and minimum wage. Change a ceiling or rate only when the government notifies an amendment. To apply a new rate from a date, use **Add new dated version**. The previous open version closes the day before. **Locked runs do not change.**

---

## 8. Worked month (happy path)

1. Header → correct company (for example JLD Minerals Private Limited).
2. Establishments → Company + Factory, PF/ESI registered as applicable → **Save**.
3. Employees → **Add employee** with Basic/HRA → Open → complete UAN and salary if needed.
4. Monthly runs → **New run** → month just closed → **Create**.
5. **Process** → fill OT/LOP → **Process** again.
6. Open **Payslip** → confirm PF ceiling ₹25,000, ESI, PT ₹0.
7. **Lock**.
8. By the 15th, pay PF and ESI on the government portals from the run totals.

Repeat for the other companies. Do not mix mine staff onto the factory company.

---

## 9. If something looks wrong

| Symptom | What to check |
|---------|----------------|
| Payroll menu missing | Role is not admin or accounts |
| “Select a company before using payroll” | Use the header company switcher |
| Legal form / type on Overview is “—” | Save **Establishments** for this company |
| Process: no salary structure | Add a structure dated on or before month-end |
| Employee missing from the run | Status inactive, exit before the month, excluded owner, or wrong company |
| ESI ₹0 on a factory | Wages above ₹21,000, headcount below 10 and not ESI-registered, or PwD ceiling |
| ESI on a mine worker | **Mine office ESI override** is on — turn it off unless they are office/HQ |
| PF ₹0 | Below 20 staff and **PF registered** not ticked |
| PF looks low vs CTC | Ceiling ₹25,000 unless **PF on actuals** is ticked |
| Bonus in net when you pay yearly | Tick **Bonus annual only** on the establishment, then re-process **before lock** |
| Minimum wage warning | Raise Basic+DA; warning does not block Process |
| Cannot Process | Run is **Locked** |
| Cannot create run | That company already has that year/month — open the existing run |
| PT deducted | Should never happen in RJ; if you see a non-zero amount, stop and tell Admin |

---

## 10. What this module does not do

Do not expect these in v1:

- Biometric or daily punch import (feed monthly days present and OT hours on Attendance)
- PF ECR / ESI return files or challan payment
- Salary income tax / TDS / Form 16
- Professional tax for other states
- Coal Mines Provident Fund
- Bank payment files or employee self-service login

Handoffs, Busy bills, and **Admin → TDS** (outward voucher slabs) are **not** salary TDS. They stay on the Accounts admin menu as before.

---

## 11. What not to do

- Do not process mine payroll on the factory company because “it is quicker”.
- Do not add the proprietor or a partner as Permanent so they get PF.
- Do not lock the run from the list without opening payslips.
- Do not change **Administration → Payroll rules** to make one person match a WhatsApp figure. Fix the employee or establishment instead.
- Do not treat Overview due dates as proof the challan was paid.
- Do not enter OT in days. The box is **hours**.
- Do not back-date a salary structure over a **locked** month expecting that payslip to change. It will not.

---

## 12. Quick map

```
Switch company
    → Establishments (once per entity)
    → Employees + salary structures
    → Monthly runs → New run
         → Process (pull staff)
         → OT hours / LOP days
         → Process again
         → Payslips
         → Lock
    → Pay PF/ESI on government portals by the 15th
```
