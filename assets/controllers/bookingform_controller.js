import {Controller} from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ["topicSelector", "dialog", "userName", "topicName"];

    static values = {
        boxesleft: Object,
        qualifications: Object,
        showQualificationModal: Boolean
    };

    connect() {
        if (this.showQualificationModalValue) {
            this.prepareQualificationModal();
            this.dialogTarget.showModal();
        }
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
