import Alpine from 'alpinejs';
import { initBulkSelect } from './admin/bulk-select.js';
import { initDeleteDialog } from './admin/delete-dialog.js';

window.Alpine = Alpine;
Alpine.start();
initDeleteDialog(document);
initBulkSelect(document);
