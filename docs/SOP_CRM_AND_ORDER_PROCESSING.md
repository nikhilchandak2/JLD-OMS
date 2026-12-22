# SOP: CRM and Order Processing

**JLD Minerals — Operations Management System**  
**Audience:** Sales, CRM, Entry, Dispatch, Accounts, Technical, Admin (Director)  
**Times:** Asia/Kolkata (IST)  
**Figures:** Outstanding, headroom, and dispatch-from-feed numbers are **never live**. They come from the last **promoted** daily file. Always read the amber/red banner on the screen.

This SOP is the click-by-click operating procedure for the live product. It is not a developer spec.

---

## 0. Golden rules (read first)

1. **New business goes on a Deal.** A new customer, or a **new grade** at an existing customer, is captured as an enquiry and walked through the **7-stage deal pipeline**.
2. **Repeat orders do not go on the pipeline.** Same customer, same (already-won) grade: use **Orders → New Order**. No deal is created. The **credit gate** is the only gate.
3. **Do not force a repeat order through the 7 stages.** Leave “Link an open deal” blank unless you are converting a deal that already exists.
4. **Technical hold does not block stage moves.** A deal waiting on Lab / Technical Support can still be advanced if exit criteria are met. The hold is a badge, not a lock.
5. **Orders move by the order screen.** Dispatch records trucks only when a Busy invoice is uploaded or mapped. Accounts checks flagged Busy invoices. There is no separate handover-note step.
6. **Missing or late feeds warn; they do not block credit evaluation.** Treat the numbers as unverified if the banner is amber or red, then get the file promoted.
7. **Winning a deal does not create an order.** After Stage 7 you still capture the physical order on **New Order** (optionally linking the deal).
8. **A visit does not clear dormancy.** Only a later **order** does. A visit only changes how loud the signal is.
9. **Pipeline charts are last night’s snapshot.** Advancing a deal today will not move `/crm/pipeline` until the nightly job runs.
10. **Company switcher** (header building icon) applies to **Orders** and **Payroll**. Always confirm the legal entity before creating an order or processing salaries.

---

## 1. Sign in and orientation

### 1.1 Login

1. Open the OMS URL.
2. Enter your **email** and **password**.
3. Click **Sign In**.
4. Your name and **role** appear at the top right. Use **Logout** from that menu when you finish.

If a menu item is missing, your role does not include it. Do not share logins.

### 1.2 Trading companies

Three live entities are used in operations (demo companies are inactive and must not be used):

- Jaichand Lal Daga
- JLD Minerals Private Limited
- J L daga Mines & Minerals

On **Orders / Dispatch / Reports** pages, open the **company switcher** in the header and select the entity you are working for **before** you create an order or record a dispatch.

### 1.3 Main menus

| Menu | Typical work |
|------|----------------|
| **CRM** | Enquiries, deals, visits, technical queue, dormant accounts, forecast, pipeline, data feeds |
| **Orders** | Order list and New Order. Dispatch has Queue, History, and Busy invoices. Accounts uses Invoice review for flagged Busy invoices |
| **Visits** | Technical **visit requests** (marketing / technical / CRM) — not the same as logging a sales visit |
| **Payroll** | Staff, monthly salary runs, payslips, PF/ESI/gratuity (Accounts and Admin). Full click-path: [SOP: Payroll](SOP_PAYROLL.md) |
| **Admin** | Parties, products, credit approvals (Director), data feeds, users |

CRM menu items (if your role can see CRM):

- Dashboard (`/crm`)
- New enquiry (`/crm/deals/new`)
- Deals (`/crm/deals`)
- Technical queue (`/crm/technical-queue`)
- Log visit (`/crm/visits/new`)
- Overdue follow-ups (`/crm/visits/overdue`)
- Dormant accounts (`/crm/dormancy`)
- Monthly forecast (`/crm/forecasts`)
- Pipeline (`/crm/pipeline`)
- Escalation inbox (`/crm/escalations`) — Admin and CRM only
- Data feeds (`/data-feeds`)

### 1.4 Roles at a glance

| Work | Who |
|------|-----|
| Create enquiry, move deal, log visit | admin, crm, sales, entry |
| See deal value | admin, crm, sales |
| Mark lost / dropped | admin, crm, sales |
| Reopen a closed deal | admin, crm |
| Work technical queue (claim / resolve) | admin, technical, crm |
| Capture an order | admin, crm, sales, entry, order_processing |
| Decide credit (Director queue) | **admin only** |
| Review flagged Busy invoices | admin, accounts |
| Upload / promote data feeds | admin, entry, crm, accounts |
| See CRM nav at all | admin, crm, entry, sales, marketing |

---

## 2. Decide the path: enquiry vs repeat order

Ask this **before** you open a form.

```
Is this a brand-new customer?
        │
        ├─ YES → Add company (if not in Parties) → CRM → New enquiry → 7-stage deal
        │
        └─ NO → Is this a NEW GRADE they have never taken from us?
                    │
                    ├─ YES → CRM → New enquiry on the existing party → 7-stage deal
                    │
                    └─ NO (same customer, known grade, repeat lift)
                              → Orders → New Order  (no deal)
```

Do **not** open New enquiry for a routine repeat truck.

---

## 3. Data freshness (every screen that shows money)

A coloured banner appears on New Order, party receivables, briefing, dispatch, credit approvals, and data feeds.

| Tone | Meaning | What you do |
|------|---------|-------------|
| Green | File promoted and on time | Use the numbers, still not live |
| Amber | Past the daily deadline | Chase the day’s upload; do not treat as live |
| Red | More than one business day old, or an entity is missing | Upload/promote that company’s file; treat outstanding as unverified |

Copy always says the figures are **not live**. There is no live Busy balance in this app.

---

## 4. Parties (accounts)

A **party** is the customer (or supplier) master. CRM treats it as the account. Orders, deals, visits, samples, and receivables all hang off the same party.

### 4.1 Find or add a company

**From CRM**

1. Open **CRM → Dashboard**.
2. Click **Add company** (`/crm/parties/new`).
3. Required: **Company name**, **Contact person**, **GST No.** (15 characters), **Phone**, **Email**.
4. Optional but useful: Address, then the profile tabs (Overview, Products & capacity, Ratings, Visit details, Technical, Commercial) including region, industry, tiles subtype, year of association, order frequency, plants, sales owner, payment track, credit limit.
5. Save. You land on the company CRM profile.

**From Admin (master list)**

1. **Admin → Parties** (`/admin/parties`).
2. Add or edit name, GST, credit limit, and commercial master data used by orders.

You may also add a party from **New Order** with the **+** next to Party (quick add). Prefer a complete CRM profile for new customers.

### 4.2 Company CRM profile (`/crm/parties/{id}`)

Open from Dashboard search, Deals, Dormancy, or Admin parties.

**Header actions**

- **Briefing** — one-page read-before-you-walk-in pack (+ Print PDF).
- **Edit company** — same tabs as Add company.
- **Add contact**.
- **Log visit** — sales visit (CRM).
- **Needs senior attention** — manual escalation (admin, crm, sales).
- **Request technical visit** — opens **Visits** (visit-requests), not the sales visit log. Roles: admin, marketing, crm.
- **Orders** — that party’s order list.

**Glance pills:** open deals, year with us, order frequency, last order, last visit, next follow-up, sales owner, payment track.

**Work each section:**

#### Contacts

1. Click **Add contact**.
2. Enter name (required). Role examples: Purchase Manager, Technical Head, Plant Head, Owner, Other.
3. Phone, email; mark primary if this is the usual person.
4. Save. At least one contact is required before a deal can leave **Qualification** (Stage 2).

#### Competitors (sales / crm / admin)

Record who else supplies this plant, which grade, and whether the intel is **factual / reported / estimated**. Do not merge those types.

#### Issues & complaints

Log quality, commercial, or service issues. Keep them open until they are actually resolved.

#### Account context

Plant / buying notes used on the deal sidebar and briefing. Fill this so the next rep is not starting from zero.

#### Visits

List of CRM sales visits. Click **Log visit** to add another.

#### Samples & trials

1. Click **Add sample**.
2. Record grade/batch and status: Sample Sent → Trial Scheduled → Trial Successful / Failed / Retesting.
3. A sample **linked to the deal** is what satisfies Stage 3 “Sample sent”.

#### Receivables & credit

- Shows group outstanding vs credit limit, with the **as-of** banner.
- **Add entry** is a manual CRM receivable line (fallback).
- Authoritative daily outstanding comes from **Data feeds → Ledger**, not from typing here.
- Credit limit is edited on the company profile / Admin → Parties.

#### Activities

1. **Log activity**.
2. Type: Call, Customer Meeting, Sales Visit, WhatsApp, Email, Note.
3. Subject, description, date/time.
4. Save. This is the activity feed on the CRM Dashboard.

### 4.3 Account briefing (`/crm/parties/{id}/briefing`)

1. Open **Briefing** from the party header.
2. Read empty yellow panels as “nobody has recorded this yet,” not as “none.”
3. Print PDF if you need a paper pack.
4. Handover notes (admin / crm / sales): write what the next owner must know. They are transitional, not a second CRM.

### 4.4 Search (Dashboard)

On **CRM → Dashboard**, type at least **two characters** in “Search contacts, competitors, and issues.” Open the matching party or record.

---

## 5. CRM Dashboard (`/crm`)

1. Stage count chips along the top = **active deals by stage** (7-stage pipeline, not the old 5-stage company funnel).
2. Shortcuts: New enquiry, Log visit, Overdue follow-ups, Dormant accounts, Forecast, Pipeline, Escalation inbox, Deals, Technical queue, Add company, Parties.
3. **Recent activity** — filter by company; Admin can also filter by sales owner. Others see themselves only.
4. **My Tasks**
   - Complete or update your tasks.
   - **Admin only:** Assign a task (assignee, due date, title, description) → **Create & assign**.

Do not use `/crm/funnel` (old 5-column Sampling / Technical Support / Re-Sampling / Trial Order / Closed board) for day-to-day work. Live pipeline work is **Deals**.

---

## 6. New enquiry (Stage 1 capture)

**When:** New customer **or** new grade at an existing customer.  
**Where:** **CRM → New enquiry** (`/crm/deals/new`).  
**Who:** admin, crm, sales, entry.

The form is five required fields (mobile-first). Optional name/notes are in **Optional details**.

### 6.1 Steps

1. Confirm the customer already exists. If not, **Add company** first, then return here.
2. **Customer \*** — select the party (A–Z list).
3. **How did the enquiry arrive? \*** — Phone call, WhatsApp, Email, Exhibition, Referral, Walk-in, Other.
4. **Grade(s) enquired \*** — e.g. `J-11, BNT-31`. Comma-separated.
5. **Indicative quantity (tonnes) \*** — number, can be decimal.
6. **Enquiry date \*** — defaults to today (IST). Change only if the enquiry was earlier.
7. Optional: **Deal name** (otherwise filled from customer + grade), **Notes**.
8. Tap **Save enquiry**.

You are taken to the deal page at **Stage 1 — Inquiry Captured**, status **Active**.

---

## 7. Working a deal (7 stages)

**Where:** **CRM → Deals** (`/crm/deals`) → open a row, or go directly to `/crm/deals/{id}`.

### 7.1 Deals list

1. Default filter: **Active deals**.
2. Change status to All / Won / Lost / Dropped.
3. Filter by stage, or **On technical hold only**.
4. Stage chips show counts.
5. Click a customer/deal to open it.

### 7.2 Deal page layout

Left:

- Current stage number + label, Active / Won / Lost / Dropped badge.
- Technical hold badge if a query is open (does **not** lock Move forward).
- **Exit criteria** for this stage (ticks = satisfied; yellow box = still needed).
- **Save stage details** for fields you type.
- **Move forward** (or **Mark deal won** on Stage 7).
- **Move back a stage** (reason required; hidden on Stage 1 or if already closed).
- **Mark lost / dropped** (reason code required).
- **Reopen deal** (admin/crm only, after close).
- **Technical queries** + **Raise technical query**.

Right:

- Deal facts (customer, owner, source, qty, grades, time in stage, value if your role can see it).
- Credit gate facts from **Stage 5 onward** (tier, status, headroom, ledger as-of · not live).
- Account knowledge (contacts / competitors / issues snapshot).
- Stage history (immutable).

### 7.3 How to leave a stage (every time)

1. Fill every **mandatory** criterion shown. Derived items (customer, source, grades, sample exists, credit) update themselves when the related record exists — you do not re-type them.
2. Click **Save stage details**.
3. When the yellow “Still needed” list is empty, **Move forward** enables.
4. Click **Move to N. {next stage}**.
5. If the button stays disabled, read the unmet list. The server will also return the same list if you force it.

Director can change which fields are mandatory (`crm_stage_exit_criteria`) without a software release. Trust **what the deal page shows today**, not a printed copy of this table.

### 7.4 Stage-by-stage (default criteria)

#### Stage 1 — Inquiry Captured

Already satisfied by capture: enquiry source, customer, grades, indicative tonnes, enquiry date.

**Move to 2. Qualification** as soon as you are ready to qualify.

#### Stage 2 — Qualification

Type and save:

- **Application confirmed** — what the material will be used for.
- **Rough monthly volume (tonnes)**.
- **Order frequency** — e.g. weekly, monthly.

Derived:

- **Decision-maker contact identified** — at least one **contact** on the party. Add it on the company profile if the tick is empty.

Then **Move to 3. Sample / Trial Dispatched**.

#### Stage 3 — Sample / Trial Dispatched

1. On the **party** page (or sample UI), **Add sample** and link it to this deal.
2. On the deal, save:
   - **Grade + batch logged**
   - **Follow-up date set**
3. **Sample sent** ticks when a sample record exists for this deal.

Then **Move to 4. Trial Feedback & Fit**.

#### Stage 4 — Trial Feedback & Fit

Save:

- **Customer feedback logged**
- **Technical fit confirmed or rejected** — `confirmed` or `rejected`
- **Reason for the technical fit decision**

If fit is rejected, you will usually **Mark lost / dropped** rather than pushing commercial stages.

Then **Move to 5. Quotation Issued**.

#### Stage 5 — Quotation Issued

Save:

- **Quoted grade code**
- **Quoted specification**
- **Quote validity date**
- **Proposed commercial terms**

Credit facts appear in the Deal card from here. Headroom is as-of the last promoted ledger.

Then **Move to 6. Negotiation / Order Confirm**.

#### Stage 6 — Negotiation / Order Confirm

Save:

- **Final terms agreed**

Derived:

- **Credit gate cleared** ticks when:
  - group exposure (outstanding + proposed deal value) is **within** the party credit limit, or
  - it is within the ~10% over-limit band, or
  - the Director has **approved** an override for this deal.
  - If there is no credit limit, or the amount is more than the band, the deal waits until the Director approves.

Save the final terms and wait for the credit check. Then move to Stage 7 and capture the order.

Then **Move to 7. Order Processing & Dispatch**.

#### Stage 7 — Order Processing & Dispatch

1. Capture the physical order: **Orders → New Order**, select the same party, optionally **Link an open deal** to this deal.
2. Credit gate on that order is evaluated on submit (see §9).
3. When the commercial deal is truly won and the order is in the system, click **Mark deal won**.
4. Won deals drop out of the Active list; history remains.

### 7.5 Move back

1. Click **Move back a stage**.
2. Type **why** (required). It is stored permanently on the event log.
3. Confirm.

### 7.6 Mark lost / dropped

1. Click **Mark lost / dropped**.
2. Outcome:
   - **Lost** — the customer said no.
   - **Dropped** — we walked away.
3. Pick a **reason** (required), for example:
   - Lost: Price too high; Quality / spec not suitable; Competitor won; Credit terms not acceptable; Freight / logistics not viable.
   - Dropped: No response; Duplicate deal; Not our product range.
   - Either: Customer project shelved; Other (see note).
4. Optional note.
5. Confirm.

### 7.7 Reopen (admin / crm)

1. On a Won / Lost / Dropped deal, **Reopen deal**.
2. Type why (required).
3. The deal returns to **Active** at its last stage.

---

## 8. Technical queries (orthogonal to stages)

Queues (default): **Technical Support**, **Lab / Testing**. Queries go to the **team**, not a named person.

### 8.1 Raise from the deal

1. On the deal, **Raise technical query**.
2. **Send to** — pick the queue.
3. **What does the customer need technically?**
4. **Send to queue**.
5. The deal shows **Technical hold — waiting on an answer**. You may still move stages if criteria are met.

### 8.2 Work the queue (`/crm/technical-queue`)

**Who resolves:** admin, technical, crm.

1. Open **CRM → Technical queue**.
2. Filter by queue and status (Open + claimed / Everything / Resolved / Cancelled). Overdue items sort first.
3. **Claim** an item so others know you have it.
4. **Resolve**:
   - How: **Answered remotely** or **Site visit**.
   - Write **what the answer was** (required) so the next rep can reuse it.
5. Save. Hold clears when no open flags remain.

A **site visit** for a technical query is **not** the same as **Log visit** (sales) or **Request technical visit** (visit-requests module). Use the queue resolution type, and log a sales visit separately if you also met commercially.

---

## 9. Repeat orders and the credit gate

**Daily path:** New order → confirm the order amount → Director clears any hold → Dispatch sends the trucks.

**Where:** **Orders → New Order** (`/orders/new`).  
**Who:** admin, crm, sales, entry, order_processing.  
**Rule:** No deal is created. Credit is the only gate. The on-screen credit check is a preview; the **server confirms** on submit.

### 9.1 Before you start

1. Switch the **header company** to the correct legal entity.
2. If the day’s ledger is missing/stale, still proceed if operations require it, but treat headroom as unverified and get the feed promoted.

### 9.2 Fill the order (every field)

#### Customer & Product

1. **Party \*** — search/select. Optional **+** to quick-add a party.
2. Read the **as-of** banner and the **credit status panel** that appears after the party is chosen (Tier 1 / 2 / 3, headroom, as-of, missing entities).
3. **Product \*** — grade. Last-ordered grade/qty/rate **prefill** when history exists.
4. Optional **Bill to another party** — invoice name differs; delivery party stays the same. Then pick **Billing party**.

#### Quantity

1. Mode: **Trucks** or **Weight (MT)**.
2. Number of trucks **or** total weight.
3. **MT per truck** (default 40).
4. Check the preview.

#### Credit gate (on this form)

1. **Order amount (₹)** — filled from last rate × tonnes when a previous rate exists. Used only for the credit check. Change it only if the rate is different, then confirm the amount.
2. **Link an open deal (optional)** — leave **“No deal — repeat order”** for repeats. Select a deal only when converting that enquiry.
3. **Reason if over the limit** — **required on submit** whenever the order is over the group credit limit (Tier 2 or 3).
4. **Add another grade** if one booking should create multiple product lines (one order per line).

#### Schedule & priority

1. **Order date \*** (default today).
2. **Priority \*** — Normal or Urgent (urgent sorts first on Dispatch).

#### Delivery

- **As needed** — default.
- **Scheduled** — pick **scheduled dispatch date** (not before order date).
- **Recurring** — trucks per delivery, frequency (days), total deliveries.

5. Check the summary card on the right.
6. Click **Create Order**. Wait for the server. Do not infer credit from the preview alone.

### 9.3 What happens on submit

The system evaluates **group outstanding** (all live companies, from the latest promoted ledger; falls back to CRM receivable entries if no ledger exists) **plus** this order’s estimated value against the party’s **credit limit**.

| Tier | Typical meaning | Order credit status | Dispatch |
|------|-----------------|---------------------|----------|
| **1** | Outstanding + this order **within** limit | **cleared** | Allowed |
| **2** | Over limit but within about **10%** | **pending_director** | **Blocked** until Director decides |
| **3** | More than the 10% band, **or no/zero credit limit** | **blocked** | **Blocked** until Director decides |

- Tier 2/3 also opens a **credit override request** with your reason.
- You are redirected to **Orders**. Note the **Order No**.
- Reps see **headroom** and **as-of**, not the raw ledger breakdown. Admin (Director) sees the full breakdown.

### 9.4 Orders list (`/orders`)

1. Filter by date range, status (Pending / Partial / Completed), party search.
2. Open an order. The list shows **Not dispatched**, **n of m trucks dispatched**, or **All trucks dispatched**, and any credit hold.
3. Credit badges:
   - **Pending Director · Dispatch on hold**
   - **On hold · Dispatch waiting**
   - Older admin credit-approval states if present

### 9.5 Director: credit approvals (`/admin/credit-approvals`)

**Who:** admin only.

1. Open **Admin → Credit Approvals**.
2. Read the ledger as-of banner.
3. **Tier 3 — decide now** (red): open the request.
   - **Approve**
   - **Approve with modified limit** (enter new group-wide limit)
   - **Reject**
   - **Call me first** (if offered)
4. **Tier 2 — batch queue** (amber): select rows → **Approve selected**, or open one and decide the same way.
5. After **Approve**, a previously waiting or blocked order can dispatch.
6. After **Reject**, the order stays blocked for dispatch.

---

## 10. After Stage 6

Winning the commercial discussion does not create an order. Capture the physical order on **Orders → New Order**, and link the deal only when this booking comes from that enquiry.

---

## 11. Dispatch the order

**Daily path:** Upload the Busy invoice. It maps to the earliest matching order and that updates dispatch. If an invoice stays unmapped, Map it by hand.

**Where:** **Dispatch → Queue** (`/dispatch`) and **Dispatch → Busy invoices**.  
**Who:** admin, dispatch, order_processing.

### 11.1 Queue

1. Confirm header **company**.
2. Read as-of banners (ledger + dispatch day file).
3. Work **urgent first, oldest first**.
4. Cards: pending orders, partially dispatched, trucks remaining, trucks today.
5. Open the order.

### 11.2 Credit block on dispatch

You **cannot** record a dispatch if the order is waiting for Director approval (`pending_director` or `blocked`), or if an older admin credit-approval row exists and is not **approved**. The order page shows whether any trucks have been dispatched.

### 11.3 Busy invoice is the dispatch

Dispatch does **not** update from a manual Record dispatch form. Upload the Busy invoice. The mapped invoice creates the dispatch on the order. Order status moves Pending → Partial → Completed as invoiced trucks go out. The Orders list shows **Not dispatched** or how many trucks have been dispatched.

### 11.4 Busy invoice upload

On the Dispatch Queue, **Upload Busy invoice** records the dispatch. Each invoice maps first to the earliest matching open order. If an invoice stays unmapped, open **Dispatch → Busy invoices**, click **Map**, and choose the order. **Remap unmapped** tries the automatic match again after a missing order is added. Flagged invoices appear for Accounts on **Invoice review**.

### 11.5 Party rejected a truck

On order detail / dispatch history: **Reject — transfer or credit note**. Either transfer the quantity to another party or issue a **credit note** (Busy CN number, amount, date). Do not silently drop the tonnes.

### 11.6 Other dispatch screens

The Dispatch menu has four pages. Extra lists sit inside those pages:

- **History** — past trucks. The **Rejected trucks** tab lists refusals, transfers and credit notes.
- **Busy invoices** — Today's Busy, All invoices, and Upload history.
- **Invoice review** — Accounts and Admin check Busy invoices that were flagged.
- **Daily Dispatch Report** stays under Reports.

---

## 12. Accounts invoice review

After trucks go out, Accounts raises the Busy invoice from the order and dispatch records. Flagged Busy invoices appear on **Dispatch → Invoice review** (`/dispatch/handoffs`) for Admin and Accounts. That list is read-only.

---

## 13. Data feeds (daily ledger and dispatch files)

**Where:** **CRM → Data feeds** or **Admin → Data feeds** (`/data-feeds`).  
**Who uploads/promotes:** admin, entry, crm, accounts.

Nothing is “live” until **Promote**. Validate ≠ live.

### 13.1 Morning (or catch-up) upload

1. Open **Data feeds**. Confirm last run, as-of, and state per company/feed.
2. **Upload a file** (`/data-feeds/upload`).
3. Choose feed:
   - **Ledger (Busy outstanding)**
   - **Dispatch day file**
4. Choose **Company**.
5. **Business date** = the date the file describes (not “today” if you are catching up).
6. Attach CSV or Excel. Templates: **Ledger template** / **Dispatch template** on that page.
7. If replacing a completed file for the same date, tick **Replace an already-completed file** (supersession). Never silent.
8. Submit → wait for **validate**.
9. Open the run. Fix rejections in the **file**, then upload a new run. Do not edit database rows.
10. **Promote**. Only then do outstanding, credit, dormancy, and forecast actuals see this day.

### 13.2 Unmatched parties

1. **Unmatched parties** (`/data-feeds/unmatched`).
2. Each row is a name in the file that did not match a `parties` record.
3. **Create alias** to the correct existing party. Do **not** create a second party for a spelling variant.
4. Next promote (or the still-open run) will attach.

### 13.3 Legacy receivables import

`/crm/import-receivables` is the old invoice-wise CSV. Prefer **Data feeds → Ledger**. The page itself says so.

---

## 14. Sales visits vs technical visit requests

| | CRM Log visit | Top-nav Visits |
|--|---------------|----------------|
| URL | `/crm/visits/new` | `/visit-requests` |
| Purpose | Sales call / plant visit log | Request a **technical** visit |
| Who | admin, crm, sales, marketing, entry | admin, marketing, technical, crm |
| Clears dormancy? | No | No |

### 14.1 Log a sales visit (from the car)

Target: under a minute, one-handed.

1. **CRM → Log visit** (party is pre-filled if you came from the company page).
2. Search **Customer** if needed.
3. **Person met** — pick a contact, or **Add a new contact** (name required).
4. **Visit date**.
5. **Purpose** / **Outcome** (type or **Speak** if the mic is available).
6. **Next planned touchpoint \*** **or** tick **No follow-up needed**.
7. Save. If the network fails, a **draft stays on the phone** — tap **Retry now**.

### 14.2 Overdue follow-ups (`/crm/visits/overdue`)

Visits whose next touchpoint has passed, with **no later visit or order**. Open a row to log the next visit.

---

## 15. Dormancy, escalations, forecast, pipeline

### 15.1 Dormant accounts (`/crm/dormancy`)

- Refreshed **nightly from orders**.
- **Urgent** vs **Watch**.
- Open the party, call them, **log a visit**, and/or take an order.
- A visit **does not** remove them from this list. An **order** does (after the nightly run).

Sales see their book; admin/crm see all.

### 15.2 Escalation inbox (`/crm/escalations`) — admin / crm

- Raised by the nightly job (or **Needs senior attention** on the party).
- The snapshot is **frozen at trigger time** (contacts, competitors, issues).
- **Acknowledge** — stops the job raising the same item again tonight. That is not the same as resolving the commercial problem.
- Resolve/dismiss with a note when the work is actually done.

### 15.3 Monthly forecast (`/crm/forecasts`)

Purpose line on screen: *this forecast exists to help production serve customers; it is not a measure of your performance.*

1. Open the worksheet for the current month.
2. Each account shows grades pre-filled from the **last three completed months of dispatches**.
3. Adjust **low / high tonnes** and **confidence** (High / Medium / Low) where reality changed.
4. **Add grade** if they will take something with no recent dispatch history.
5. Save each account.
6. Admin can **Lock period** so reps cannot edit further.
7. **Forecast vs actual** (`/crm/forecasts/actuals`) is a production-planning view, not a scorecard.

### 15.4 Pipeline (`/crm/pipeline`)

- **Nightly snapshot.** Lost/dropped are out of active counts. Technical hold time is **not** stall time.
- Tabs: **By stage**, **Time in stage**.
- Filters: owner, grade, date from/to.
- **Excel** export.
- Do not expect today’s stage moves to appear until tomorrow’s job.

---

## 16. End-to-end scenarios

### Scenario A — New customer, first grade (full CRM then order)

1. Sign in. (Company switcher later, when you raise the order.)
2. **CRM → Add company** — name, GST, phone, email, contact, credit limit if known.
3. Add **decision-maker contact**.
4. **CRM → New enquiry** — five fields → Save.
5. Qualify (Stage 2) → save application, volume, frequency.
6. Send sample; log sample on the party/deal (Stage 3).
7. Log trial feedback and fit (Stage 4).
8. Quote (Stage 5). Check credit facts vs as-of banner.
9. Agree terms (Stage 6). Advance to Stage 7.
10. **Orders → New Order** — same party, product, qty; **link the open deal**; order amount; reason if over limit. Submit.
11. If **blocked**, wait for **Admin → Credit Approvals**.
12. Upload the Busy invoice. Dispatch updates only after that invoice maps to the order.
13. Accounts invoices in Busy, then the invoice is uploaded to OMS.
14. On the deal, **Mark deal won**.
15. Upload/promote today’s **ledger** and **dispatch day file**.

### Scenario B — Existing customer, repeat grade (no deal)

1. Switch company in the header.
2. **Orders → New Order**.
3. Select party (credit preview + prefill).
4. Leave deal = **No deal — repeat order**.
5. Qty, value, reason if over limit, schedule.
6. Submit. Work credit queue if Tier 2/3.
7. Dispatch as in Scenario A from step 12.

### Scenario C — Existing customer, **new** grade

Treat as **Scenario A** from step 4 (new enquiry on the existing party). Do not skip the sample/trial stages because they already buy another grade.

### Scenario D — Technical stuck, commercial still moving

1. On the deal, **Raise technical query** → Lab / Technical Support.
2. Technical claims and resolves on **Technical queue**.
3. Sales continues to fill criteria and may **Move forward** while the hold badge is visible.
4. If a plant visit is needed, resolve as **Site visit** and/or raise a **technical visit request**.

---

## 17. Admin / Director extras

| Screen | Use |
|--------|-----|
| Admin → Parties / Products | Master data for orders and CRM |
| Admin → Users | Roles |
| Admin → Credit Approvals | Tier 2/3 decisions |
| Admin → Reminders | Payment reminder emails |
| Admin → TDS | TDS |
| Admin → Import Bills (Busy) | Bill import (legacy path vs data feeds) |
| Admin → Busy Integration | Busy link settings |
| Admin → Data feeds | Same feed console as CRM |
| **Payroll** (top menu, not under Admin) | Establishments, employees, monthly runs, payslips. Accounts + Admin. See [SOP: Payroll](SOP_PAYROLL.md) |

Credit **tier bands** (the 10% Tier 2 ceiling) are per company. Changing a band does not rewrite old evaluations; new orders use the new band.

---

## 18. What not to do

- Do not create a deal for a routine repeat order.
- Do not create a second party for “ABC Pvt Ltd” vs “ABC Private Limited” — **alias** the feed name.
- Do not treat CRM receivable **Add entry** or Import receivables as a substitute for the daily ledger promote.
- Do not expect `/crm/pipeline` or dormancy to update the same afternoon.
- Do not dispatch a **blocked** order.
- Do not use the old **Sales Funnel** board (`/crm/funnel`) as the live pipeline.
- Do not assume credit numbers are Busy-live.

---

## 19. Quick troubleshooting

| Symptom | Check |
|---------|--------|
| Move forward disabled | Yellow unmet list; Save stage details; sample/contact actually saved |
| Cannot leave Stage 6 | Save final terms and clear the credit check |
| Credit panel empty / “not live” | Promote today’s ledger; unmatched party aliases |
| Submit asks for a reason | Order is over limit — fill **Reason if over the limit** |
| Cannot dispatch | Credit **blocked**, or old credit approval not approved |
| Deal not in Active list | Filter includes Won/Lost/Dropped; or you are looking at Funnel |
| Customer missing on New enquiry | Create party first |
| Draft visit banner | Tap **Retry now** (saved on the device) |
| Unmatched feed names | `/data-feeds/unmatched` → alias |
| Duplicate file refused | Tick supersede only if Director confirms the previous file was wrong |
| Pipeline bars wrong today | Wait for nightly snapshot; use Deals list for live stages |

---

## 20. Related operator notes

- Daily feed failures, unmatched aliases, dormancy thresholds, and pipeline stall: `docs/CRM_OPERATOR_RUNBOOK.md`
- This SOP is the full how-to for CRM **together with** order processing. Keep both; the runbook is the one-pager for feeds and nightly jobs.
