import Alpine from 'alpinejs';
import { initDeleteDialog } from './admin/delete-dialog.js';

window.Alpine = Alpine;
Alpine.start();
initDeleteDialog(document);
