import './bootstrap';

import Alpine from 'alpinejs';
import billingWorkspace from './billing-workspace';

window.Alpine = Alpine;
Alpine.data('billingWorkspace', billingWorkspace);

Alpine.start();
