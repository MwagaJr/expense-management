import { Component, computed, input } from '@angular/core';
import {
  mdiAccountGroupOutline, mdiAlertCircleOutline, mdiAlertOutline, mdiBellOutline, mdiCashMultiple, mdiChartBoxOutline, mdiCheck, mdiClipboardCheckOutline, mdiClose,
  mdiCogOutline, mdiCommentTextOutline, mdiDeleteOutline, mdiDownload, mdiFileChartOutline, mdiFolderMultipleOutline, mdiFolderOutline, mdiHistory, mdiLogout, mdiMagnify,
  mdiMenu, mdiPencilOutline, mdiPlus, mdiReceiptTextOutline, mdiScaleBalance, mdiSwapHorizontal, mdiTrayArrowUp, mdiUndo, mdiViewDashboardOutline,
} from '@mdi/js';

const ICONS = {
  users: mdiAccountGroupOutline, error: mdiAlertCircleOutline, warning: mdiAlertOutline, bell: mdiBellOutline, cash: mdiCashMultiple, chart: mdiChartBoxOutline, check: mdiCheck,
  approvals: mdiClipboardCheckOutline, close: mdiClose, settings: mdiCogOutline, comment: mdiCommentTextOutline, delete: mdiDeleteOutline, download: mdiDownload,
  financial: mdiFileChartOutline, folders: mdiFolderMultipleOutline, folder: mdiFolderOutline, history: mdiHistory, logout: mdiLogout, search: mdiMagnify, menu: mdiMenu,
  edit: mdiPencilOutline, plus: mdiPlus, receipt: mdiReceiptTextOutline, adjust: mdiScaleBalance, rates: mdiSwapHorizontal, upload: mdiTrayArrowUp, undo: mdiUndo, dashboard: mdiViewDashboardOutline,
};
export type IconName = keyof typeof ICONS;

@Component({
  selector: 'app-icon',
  template: '<svg viewBox="0 0 24 24" [attr.width]="size()" [attr.height]="size()" aria-hidden="true"><path [attr.d]="path()" fill="currentColor" /></svg>',
  styles: ':host { display: inline-flex; flex: none }',
})
export class Icon {
  name = input.required<IconName>();
  size = input(20);
  path = computed(() => ICONS[this.name()]);
}
