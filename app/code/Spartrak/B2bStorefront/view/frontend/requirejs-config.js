/**
 * The B2B page widgets. Each is loaded only by the template that mage-inits it
 * (business/join, business/account), never globally; both extend
 * js/application-form.js, which neither page loads on its own.
 */
var config = {
    map: {
        '*': {
            spartrakB2bWizard: 'Spartrak_B2bStorefront/js/wizard',
            spartrakB2bAccount: 'Spartrak_B2bStorefront/js/business-account'
        }
    }
};
