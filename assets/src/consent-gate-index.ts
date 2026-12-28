import { holdGtmUntilConsent } from './consent-gate';

// The browser tests find this script in a page by its `gtmVariable:"dataLayer"`.
holdGtmUntilConsent( { window, gtmVariable: 'dataLayer' } );
