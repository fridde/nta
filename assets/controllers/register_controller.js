import {Controller} from '@hotwired/stimulus';
import Req from "Req";
import Toasthandler from "Toasthandler";

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['firstName', 'lastName', 'school', 'submit'];

    static values = {
        registerUrl: String,
        confirmationUrl: String,
    };

    register() {
        const userData = JSON.parse(this.element.dataset.user || '{}') || {};

        const payload = {
            ...userData,
            FirstName: this.firstNameTarget.value,
            LastName: this.lastNameTarget.value,
            Schools: [this.schoolTarget.value],
        };

        this.submitTarget.toggleAttribute('disabled', true);

        Req.create()
            .setUrl(this.registerUrlValue)
            .addToData('user_data', payload)
            .setSuccessHandler((response) => {
                window.location.href = response.redirect || this.confirmationUrlValue;
            })
            .setErrorHandler((error) => {
                this.submitTarget.removeAttribute('disabled');
                Toasthandler.showErrorToast(error);
            })
            .send();
    }
}
