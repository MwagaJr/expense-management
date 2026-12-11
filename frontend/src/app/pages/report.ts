import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { Api, errorMessage } from '../core/api';
import { Auth } from '../core/auth';
import { Adjustment, Expense, Flag, HistoryEntry, METHODS, Receipt, ReportDetail, STATUS, Status } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Day, Money, StatusTag, today } from '../shared/format';
import { Icon } from '../shared/icon';

const ACTIONS: Record<string, string> = {
  submitted: 'submitted the report', recalled: 'took the report back', review_started: 'started the review', rejected: 'rejected the report',
  correction_requested: 'asked for a correction', commented: 'commented', reimbursed: 'completed the reimbursement',
};

@Component({
  imports: [FormsModule, RouterLink, MatButtonModule, MatFormFieldModule, MatInputModule, Day, Money, StatusTag, Icon],
  templateUrl: './report.html',
  styleUrl: './report.scss',
})
export class ReportPage {
  private api = inject(Api);
  private router = inject(Router);
  private dialogs = inject(Dialogs);
  auth = inject(Auth);
  id = input.required<string>();
  view = signal<ReportDetail | null>(null);
  error = signal('');
  busy = signal(false);
  comment = signal('');
  receipt = signal<{ list: Receipt[]; merchant: string } | null>(null);
  methods = METHODS;

  /** The main path. Rejected and returned reports show where they left it. */
  steps = computed(() => {
    const v = this.view();
    if (!v) return [];
    const path: Status[] = ['draft', 'submitted', 'manager_review', 'finance_review', 'approved', 'reimbursed'];
    let status = v.data.status;
    if (!path.includes(status)) status = [...v.detail.history].reverse().find((h) => h.to_status === status && path.includes(h.from_status))?.from_status ?? 'submitted';
    const at = path.indexOf(status);
    return path.map((s, i) => ({ label: STATUS[s].label, state: i < at || (i === at && v.data.status === 'reimbursed') ? 'done' : i === at ? (path.includes(v.data.status) ? 'now' : 'stopped') : '' }));
  });

  constructor() {
    effect(() => { this.id(); untracked(() => this.load()); });
  }

  async load() {
    try {
      this.view.set(await this.api.get<ReportDetail>(`/reports/${this.id()}`));
      this.error.set('');
    } catch (e) {
      this.error.set(e instanceof HttpErrorResponse && e.status === 404 ? 'This report does not exist or is not shared with you.' : errorMessage(e));
    }
  }

  describe = (h: HistoryEntry) => (h.action === 'approved' ? `approved for ${h.stage === 'manager' ? 'the manager stage' : 'Finance'}` : (ACTIONS[h.action] ?? h.action));
  flagsFor = (e: Expense) => this.view()!.data.flags.filter((f) => f.expense_id === e.id);
  previewUrl = (r: Receipt) => this.api.url(`/receipts/${r.id}/preview`);
  fileUrl = (r: Receipt) => this.api.url(`/receipts/${r.id}/file`);
  openReceipts(e: Expense) { this.receipt.set(this.receipt()?.list === e.receipts ? null : { list: e.receipts, merchant: e.merchant }); }

  private post = (action: string, body: object = {}) => this.api.post<ReportDetail>(`/reports/${this.id()}/${action}`, body).then((v) => { this.view.set(v); return true; });

  private async run(work: () => Promise<unknown>, message?: string) {
    this.busy.set(true);
    try {
      await work();
      if (message) this.dialogs.say(message);
    } catch (e) {
      this.dialogs.fail(e);
      this.load();
    }
    this.busy.set(false);
  }

  startReview = () => this.run(() => this.post('start-review'));

  async submit() {
    this.busy.set(true);
    try {
      await this.post('submit');
      this.dialogs.say('Report submitted');
    } catch (e) {
      const code = e instanceof HttpErrorResponse ? e.error?.code : '';
      const list = () => ((e as HttpErrorResponse).error.details as Flag[]).map((f) => f.message);
      if (code === 'policy_warnings') {
        await this.dialogs.form({ title: 'Check before submitting', message: 'Your approvers will see these warnings:', list: list(), action: 'Submit anyway', submit: () => this.post('submit', { acknowledge_warnings: true }) });
      } else if (code === 'policy_blocked') {
        this.dialogs.form({ title: 'This report cannot be submitted', message: 'It breaks a spending limit:', list: list(), action: 'OK', submit: async () => true });
      } else this.dialogs.fail(e);
    }
    this.busy.set(false);
  }

  recall = () => this.run(() => this.post('recall'), 'The report is a draft again');
  approve = () => this.dialogs.form({ title: 'Approve this report?', fields: [{ key: 'comment', label: 'Comment (optional)', type: 'textarea', optional: true }], action: 'Approve', submit: (v) => this.post('approve', v) });
  reject = () => this.dialogs.form({ title: 'Reject this report?', message: 'Rejection is final. To let the employee fix something, request a correction instead.', fields: [{ key: 'comment', label: 'Reason', type: 'textarea' }], action: 'Reject', danger: true, submit: (v) => this.post('reject', v) });
  correct = () => this.dialogs.form({ title: 'Request a correction', message: 'The employee can edit the report and submit it again.', fields: [{ key: 'comment', label: 'What needs to change', type: 'textarea' }], action: 'Send back', submit: (v) => this.post('request-correction', v) });

  addComment = () => this.run(async () => { await this.post('comments', { comment: this.comment() }); this.comment.set(''); });

  async remove() {
    const done = await this.dialogs.form({ title: 'Delete this report?', message: 'The expenses are kept, and can go on another report.', action: 'Delete', danger: true, submit: () => this.api.delete(`/reports/${this.id()}`) });
    if (done) this.router.navigateByUrl('/reports');
  }

  pay() {
    return this.dialogs.form({
      title: 'Record a payment', message: 'This records a payment you have already made. No money is sent.', action: 'Record payment',
      value: { amount: this.view()!.data.outstanding, method: 'bank_transfer', paid_on: today() },
      fields: [
        { key: 'amount', label: `Amount in ${this.auth.meta().base_currency}`, type: 'number' }, { key: 'method', label: 'Method', type: 'select', options: Object.entries(METHODS).map(([value, label]) => ({ value, label })) },
        { key: 'payment_reference', label: 'Payment reference' }, { key: 'paid_on', label: 'Paid on', type: 'date', max: today() }, { key: 'notes', label: 'Notes (optional)', type: 'textarea', optional: true },
      ],
      submit: async (v) => { await this.api.post(`/reports/${this.id()}/reimbursements`, v); await this.load(); },
    });
  }

  adjust(e: Expense) {
    return this.dialogs.form({
      title: `Adjust ${e.merchant}`, message: 'An administrator must authorize this before the amount changes.', action: 'Request adjustment', value: { new_amount: e.approved_amount },
      fields: [{ key: 'new_amount', label: `New amount in ${this.auth.meta().base_currency}`, type: 'number' }, { key: 'reason', label: 'Reason', type: 'textarea' }],
      submit: async (v) => { await this.api.post(`/report-items/${e.item_id}/adjustments`, v); await this.load(); },
    });
  }

  decide = (a: Adjustment, approve: boolean) => this.run(async () => { await this.api.post(`/adjustments/${a.id}/decide`, { approve }); await this.load(); });
}
