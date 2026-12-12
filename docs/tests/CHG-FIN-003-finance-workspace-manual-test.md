# CHG-FIN-003 — Finance workspace manual acceptance checklist

Automated frontend test framework is not configured in `frontend/package.json`; do not treat this checklist as an executed test.

## Access control
- [ ] User without Finance permissions sees the access-denied state.
- [ ] Cash-bank viewer can open Cash & Bank and Transfer Bank tabs.
- [ ] Reconciliation viewer can open Rekonsiliasi tab.
- [ ] Receipt/payment viewer can open Penerimaan & Pembayaran tab.
- [ ] Manage permissions expose the relevant create forms; view-only users do not see them.

## Cash & Bank
- [ ] Account list shows code, name, type, branch, currency, GL account and active state.
- [ ] Account creation posts required IDs and optional branch to `POST /api/v1/finance/cash-bank/accounts`.
- [ ] Transaction creation posts transaction number, account, type, date, currency, amount, base amount and caller-provided status.
- [ ] Invalid account/currency/branch is surfaced as API validation error.
- [ ] No UI action claims that cash balance or GL journal was updated.

## Transfer and reconciliation
- [ ] Transfer form requires distinct source and destination accounts and displays API errors.
- [ ] UI explains that current transfer endpoint creates a transfer header only.
- [ ] Reconciliation header form submits date range and opening/closing balances.
- [ ] UI does not imply bank statement lines were imported or matched automatically.

## Customer receipt and supplier payment
- [ ] Active payment methods are loaded and displayed.
- [ ] Customer receipt form submits draft data and displays the returned status in the refreshed list.
- [ ] Supplier payment form submits draft data and displays the returned status in the refreshed list.
- [ ] Branch/customer/supplier/currency/account IDs are validated by backend and errors are displayed.
- [ ] No posting, allocation, outstanding balance or journal generation is implied.

## Responsive and accessibility
- [ ] Tabs are keyboard-operable and expose selected state.
- [ ] Tables are horizontally scrollable on narrow screens.
- [ ] Loading, empty, success and error states are readable.


## Bank reconciliation line matching extension
- [ ] Reconciliation viewer sees statement lines and their linked cash/bank transaction, if any.
- [ ] Reconciliation manager can link a line to a transaction belonging to the same cash/bank account and within the reconciliation date range.
- [ ] Reconciliation manager can clear a transaction link by selecting the empty option or submitting a blank transaction ID.
- [ ] Match status is passed through to the API as supplied; UI does not impose undocumented status vocabulary.
- [ ] API validation errors are displayed and the page refreshes after a successful match update.
- [ ] A transaction from another cash/bank account or outside the statement period is rejected by the backend.


## Initial statement line creation
- [ ] A reconciliation can be created with one initial statement line from the Finance workspace.
- [ ] Optional statement reference and optional transaction link can be left blank.
- [ ] Backend rejects a statement line date outside the reconciliation period.
- [ ] Backend rejects a linked transaction belonging to another cash/bank account or outside the period.
- [ ] A reconciliation without an initial line can still be created.


## Initial statement line creation
- [ ] A reconciliation can be created with one initial statement line from the Finance workspace.
- [ ] Optional statement reference and optional transaction link can be left blank.
- [ ] Backend rejects a statement line date outside the reconciliation period.
- [ ] Backend rejects a linked transaction belonging to another cash/bank account or outside the period.
- [ ] A reconciliation without an initial line can still be created.


## Initial statement line creation
- [ ] A reconciliation can be created with one initial statement line from the Finance workspace.
- [ ] Optional statement reference and optional transaction link can be left blank.
- [ ] Backend rejects a statement line date outside the reconciliation period.
- [ ] Backend rejects a linked transaction belonging to another cash/bank account or outside the period.
- [ ] A reconciliation without an initial line can still be created.


## Receipt/payment exchange-rate input
- [ ] Customer Receipt form accepts an optional positive exchange rate and submits it when supplied.
- [ ] Supplier Payment form accepts an optional positive exchange rate and submits it when supplied.
- [ ] Leaving exchange rate blank omits the field and retains the API's existing nullable behavior.
- [ ] No UI conversion or base-currency calculation is assumed from this field.


## Payment allocation API acceptance (backend)
- [ ] Customer Receipt allocation is rejected unless receipt and Sales Invoice are both posted.
- [ ] Supplier Payment allocation is rejected unless payment and Purchase Invoice are both posted.
- [ ] Customer/supplier mismatch and currency mismatch are rejected.
- [ ] Allocation is rejected when it exceeds remaining payment amount.
- [ ] Allocation is rejected when it exceeds invoice outstanding.
- [ ] Repeated partial allocations for the same payment/invoice pair accumulate without creating duplicate pair rows.
- [ ] Actor must have branch access to both payment and invoice.


## AR/AP Outstanding
- [ ] AR Outstanding shows only posted Sales Invoices with positive outstanding.
- [ ] AP Outstanding shows only posted Purchase Invoices with positive outstanding.
- [ ] Allocated totals include allocations linked to posted receipts/payments only.
- [ ] Outstanding equals invoice grand total less posted allocation total at invoice currency precision.
- [ ] Users only see invoices in branches they can access.
- [ ] Branch and customer/supplier filters constrain results; pagination respects the requested page size.
- [ ] Fully allocated invoices are omitted; partially allocated invoices remain visible.


## Finance workspace partial data failure
- [ ] If AR Outstanding fails to load, successful cash/bank, reconciliation, receipt and payment datasets remain visible.
- [ ] If AP Outstanding fails to load, successful AR Outstanding and other finance datasets remain visible.
- [ ] The workspace displays the failed request error without replacing successful data with an empty state.
- [ ] Draft Customer Receipt cannot be allocated to a posted Sales Invoice.
- [ ] Draft Supplier Payment cannot be allocated to a posted Purchase Invoice.
