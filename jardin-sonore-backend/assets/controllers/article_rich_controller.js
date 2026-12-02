import MailingIntroController from './mailing_intro_controller.js';

export default class extends MailingIntroController {
    connect() {
        this.initializeRow(this.element);
    }

    // Article fields are selected by the surrounding article editor.
    updateFields() {}
}
