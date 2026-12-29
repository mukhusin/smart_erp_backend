# Smart ERP delivery plan

Updated 29 December 2026 · Laravel backend and Angular frontend

**Start with FIN-01.** Trace a supplier invoice from goods receipt to payment and agree how one invoice covering multiple deliveries should be represented. Preserve valid split deliveries while preventing double payment.

## How to follow this plan

Use this file as the shared backlog for both repositories. The order assumes an institution with procurement, payroll and stores. Revisit commercial priorities if the first deployment needs retail or manufacturing.

- Pick the first unblocked item in the current phase. Record its ID, owner, status and next action in the work log below. Use the same ID in both repositories.
- Verify the current implementation before building. If the workflow already passes its acceptance checks, link the evidence and close the item. Record partial coverage and build only the missing pieces.
- Keep the checkbox open during development and review. Check it when the acceptance criteria and completion checklist pass. Record blockers, decisions and deferred scope with reasons.
- At each phase review, demonstrate the exit scenario with representative users and update the next priorities. Estimates and owners remain open until the team assigns them.

## Work log

| ID | Status | Owner | Next action or evidence |
|---|---|---|---|
| FIN-01 | Ready | Unassigned | Trace receipt, invoice, voucher and payment records. Document duplicate and split-delivery examples. |

## Phase 1 — Financial controls and release readiness

- [ ] **FIN-01 · Supplier invoice identity.** Check existing duplicates by company and supplier using read-only queries on a test copy. Agree number normalization, correction rules and how to allocate one invoice across receipts. Enforce the agreed identity in storage and the API. Show the conflicting record to authorised users. Test concurrent submissions, retries, edits, separate suppliers and separate companies. Preserve existing records during migration.
- [ ] **FIN-02 · Invoice matching.** Extend the current total-based match where line details are available. Compare ordered prices, accepted quantities, tax and tolerances. Test offsets where two incorrect lines produce the right total. Verify unresolved mismatches prevent payment and approved exceptions have an audit trail.
- [ ] **FIN-03 · Supplier accounts.** Reconcile existing procurement bills and vouchers with the ledger before adding independent bills, partial settlements, credit and debit notes, statements and ageing. Verify an invoice appears once and the outstanding balance agrees with the payable control account.
- [ ] **INV-01 · Supplier returns.** Link a return to an accepted receipt and track batches or serials. Prevent excess returns. Verify stock, supplier credit, tax and journal entries agree for paid and unpaid bills.
- [ ] **INV-02 · Store controls.** Review quarantine, damage, expiry, replenishment and stock reservations. Demonstrate that unavailable stock cannot be issued and repeated alerts cannot create duplicate requisitions.
- [ ] **QA-01 · API and screen coverage.** Recheck the 94 generated functions flagged by the initial text scan. Classify each as a direct call, alternative implementation, intentional API-only function, obsolete operation or missing UI. Link evidence and test critical workflows through the browser. Track confirmed gaps separately.
- [ ] **OPS-01 · Access and recovery.** Verify company isolation, role restrictions, approval separation, privileged account authentication and audit history. Restore database and uploaded documents together in an isolated environment. Record recovery time, data loss window and repeatable recovery steps.

**Exit scenario** — Order goods, receive two deliveries, enter the invoice, retry it, resolve a mismatch, return some stock and pay the remaining balance. Finance and stores reconcile the supplier statement, stock movements and ledger. Record browser and recovery results.

### Finance extensions

- [ ] **FIN-04 · Foreign currencies.** Confirm transaction currencies and rate sources. Test foreign invoices, settlement, period-end revaluation and exchange gains or losses. Complete before enabling foreign-currency transactions.
- [ ] **FIN-05 · Finance automation.** Prioritise recurring journals, scheduled invoices, cash forecasts and bank imports. Test repeat runs and reconcile forecasts against actual cash movements.

## Phase 2 — Employee and institutional operations

- [ ] **DOC-01 · Document management.** Reuse existing attachments. Add searchable metadata, access rules, version history, approvals and retention settings. Prove restricted records stay private through search and downloads.
- [ ] **HR-01 · Recruitment.** Track approved vacancies, applicants, shortlists, interview scores and offers. Convert an accepted offer into one employee record without re-entry.
- [ ] **HR-02 · Onboarding.** Assign departmental checklists for documents, accounts, assets and induction. Show overdue tasks and completion evidence.
- [ ] **HR-03 · Exit and clearance.** Connect handover, asset returns, loans, leave balances, access removal, exit interviews and final payroll. Verify unsettled items remain visible until resolved.
- [ ] **HR-04 · Learning and development.** Link training needs to appraisals, budgets, attendance and certificate expiry. Report planned and actual training costs.
- [ ] **HR-05 · Employee relations.** Track confidential complaints, hearings, decisions and appeals. Verify access restrictions and case history.
- [ ] **OPS-02 · Helpdesk and facilities.** Connect service tickets, escalation deadlines, preventive maintenance, work orders, parts and costs. Trace a ticket through closure.
- [ ] **RISK-01 · Risk management.** Link risk owners, assessments, mitigation deadlines and supporting evidence to audit findings. Report overdue actions.

**Exit scenario** — Hire an applicant, issue an asset, record training and complete an exit. Verify the employee history, returned assets, account status and final payroll together.

## Phase 3 — Projects, sales and external services

- [ ] **PRJ-01 · Project costing.** Connect plans, milestones, tasks, resources, budgets and actual expenditure. Reconcile a project's costs with accounting.
- [ ] **SAL-01 · Sales.** Connect quotations, orders, reservations, dispatch, invoices, receipts and returns to existing inventory and receivables. Test partial fulfilment and credit notes.
- [ ] **CRM-01 · Customer relationships.** Convert a lead into an opportunity, customer and quotation while retaining interaction history.
- [ ] **PORT-01 · External portals.** Start with supplier submissions and payment status, then customer statements and service requests. Verify each external account sees only its own records.
- [ ] **INT-01 · Local integrations.** Confirm provider access and organisational needs for banks, mobile money, TRA, GePG, NeST, statutory schemes and hospital systems. Create a separate item for each selected provider. Verify sandbox transactions, retries, reconciliation and failure handling before activation.
- [ ] **REP-01 · Reporting.** Add role-scoped dashboards, saved filters, scheduled reports and exports. Reconcile totals with source transactions and check recipient permissions.

**Exit scenario** — Demonstrate one project from budget to actual cost and one sale from quotation to collection and partial return. Reconcile enabled integrations against provider statements.

## Phase 4 — Expansion by deployment need

- [ ] **FIN-06 · Group accounting.** Match intercompany balances and eliminate internal transactions in consolidated statements. Resolve currency conversion first for mixed-currency groups.
- [ ] **FLT-01 · Fleet tracking.** Select supported devices and test live positions, trip replay, geofences and offline recovery.
- [ ] **UX-01 · Mobile and productivity.** Prioritise approvals, global search, notification preferences, barcode scanning and offline work. Verify synchronisation avoids duplicate submissions.
- [ ] **IND-01 · Industry options.** Scope POS against cashier shifts and till reconciliation, or manufacturing against bills of materials, production orders and costing. Schedule only for a confirmed deployment.

**Exit scenario** — Pilot each selected capability at one site and record operational acceptance before wider rollout.

## Completion checklist for each work item

1. Document current behaviour, acceptance examples, dependencies and affected roles. Include failure and reversal cases where relevant.
2. Implement applicable Laravel rules, permissions, company scoping, audit events and migrations. Document data migration and recovery steps.
3. Update the [OpenAPI contract](api-contract/openapi.json) for API changes. Run `npm run api:generate` in the frontend and review the generated changes. Implement Angular navigation, forms, validation, translations and error states as applicable.
4. Run relevant backend tests with `php artisan test --filter=TestClassName` using an isolated test database. Run `npm test -- --watch=false` and `npm run build` for frontend changes. Run the full backend suite before release.
5. Demonstrate the workflow with permitted and restricted roles in a test environment. Record test results, remaining limitations, reviewer and links to both repositories' changes in the work log.

## Starting references

- [Supplier invoice validation](Modules/Procurement/Http/Requests/SupplierInvoiceRequest.php), [receipt matching and billing](Modules/Procurement/Actions/ManageReceipts.php), [voucher processing](Modules/Payments/Actions/ManageVouchers.php) and [purchase flow tests](Modules/Procurement/Tests/Feature/PurchaseFlowTest.php)
- [Stock document types](Modules/Inventory/Models/StockDocument.php) and [HRMS migration history](hrms-gap-list.md)
- [Deployment notes](deployment.md) and [historical development notes](system-development-progress.md)
