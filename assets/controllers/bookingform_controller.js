import {Controller} from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ["topicSelector", "dialog", "userName", "topicName", "boxesWarning"];

    static values = {
        boxesleft: Object,
        qualifications: Object,
        showQualificationModal: Boolean
    };

    connect() {
        const periodSelect = this.element.querySelector('#box_booking_form_Period');
        const nrBoxesInput = this.element.querySelector('#box_booking_form_NrBoxes');

        periodSelect?.addEventListener('change', () => this.checkBoxesAvailable());
        this.topicSelectorTarget?.addEventListener('change', () => this.checkBoxesAvailable());
        nrBoxesInput?.addEventListener('input', () => this.checkBoxesAvailable());

        if (this.showQualificationModalValue) {
            this.prepareQualificationModal();
            this.dialogTarget.showModal();
        }

        this.checkBoxesAvailable();
    }

    updateTopicsAvailable(event) {
        const period = event.target.value;
        for (let option of this.topicSelectorTarget.options) {
            let available = this.boxesleftValue[period][option.value];
            if(available === 0){
                option.setAttribute('disabled', 'disabled');
            } else {
                option.removeAttribute('disabled');
            }
        }
        this.checkBoxesAvailable();
    }

    checkBoxesAvailable() {
        const periodSelect = this.element.querySelector('#box_booking_form_Period');
        const topicSelect = this.element.querySelector('#box_booking_form_Topic');
        const nrBoxesInput = this.element.querySelector('#box_booking_form_NrBoxes');

        if (!periodSelect || !topicSelect || !nrBoxesInput) {
            return;
        }

        const periodId = periodSelect.value;
        const topicId = topicSelect.value;
        const requested = parseInt(nrBoxesInput.value, 10);

        if (!periodId || !topicId || isNaN(requested) || requested < 1) {
            this.clearBoxesWarning(nrBoxesInput);
            return;
        }

        const available = this.boxesleftValue[periodId]?.[topicId];
        if (available === undefined || requested <= available) {
            this.clearBoxesWarning(nrBoxesInput);
            return;
        }

        const message = `Det finns inte så många lådor som du vill ha! Endast ${available} lådor finns tillgängliga för detta tema.`;
        this.boxesWarningTarget.textContent = message;
        this.boxesWarningTarget.classList.remove('d-none');
        nrBoxesInput.setCustomValidity(message);
    }

    clearBoxesWarning(nrBoxesInput) {
        this.boxesWarningTarget.textContent = '';
        this.boxesWarningTarget.classList.add('d-none');
        nrBoxesInput.setCustomValidity('');
    }

    checkQualification(event) {
        const boxOwnerSelect = this.element.querySelector('#box_booking_form_BoxOwner');
        const topicSelect = this.element.querySelector('#box_booking_form_Topic');
        const userId = boxOwnerSelect?.value;
        const topicId = topicSelect?.value;

        if (!userId || !topicId) {
            return;
        }

        const qualifiedTopics = this.qualificationsValue[userId] ?? [];
        if (qualifiedTopics.includes(topicId)) {
            return;
        }

        event.preventDefault();
        this.prepareQualificationModal();
        this.dialogTarget.showModal();
    }

    prepareQualificationModal() {
        const boxOwnerSelect = this.element.querySelector('#box_booking_form_BoxOwner');
        const topicSelect = this.element.querySelector('#box_booking_form_Topic');

        this.userNameTarget.textContent = boxOwnerSelect?.selectedOptions[0]?.textContent.trim() ?? '';
        this.topicNameTarget.textContent = topicSelect?.selectedOptions[0]?.textContent.trim() ?? '';
    }

    cancelQualification() {
        this.dialogTarget.close();
    }

    registerForCourse() {
        const form = this.element.querySelector('form');
        if (!form) {
            return;
        }

        let input = form.querySelector('input[name="register_for_course"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'register_for_course';
            input.value = '1';
            form.appendChild(input);
        } else {
            input.value = '1';
        }

        form.requestSubmit();
    }
}
