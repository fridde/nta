import {Controller} from '@hotwired/stimulus';
import Req from "Req";
import Toasthandler from "Toasthandler";

/* stimulusFetch: 'lazy' */
export default class extends Controller {

    static targets = ['topic', 'list', 'saveButton'];

    static values = {
        listUrl: String,
        saveUrl: String,
    };

    draggedElement = null;

    connect() {
        this.loadList();
    }

    updateInventoryList() {
        this.loadList();
    }

    loadList() {
        const topic = this.topicTarget.value;
        this.listTarget.innerHTML = '';

        if (!topic) {
            return;
        }

        Req.create()
            .setMethod('GET')
            .setUrl(this.listUrlValue + encodeURIComponent(topic))
            .setSuccessHandler((data) => this.renderList(data.rows ?? []))
            .setErrorHandler((error) => Toasthandler.showErrorToast(error))
            .send();
    }

    renderList(rows) {
        this.listTarget.innerHTML = '';

        rows.forEach((row) => {
            const listItem = document.createElement('li');
            listItem.className = 'list-group-item sortable-inventory-item';
            listItem.draggable = true;
            listItem.dataset.inventoryId = row.id;
            listItem.textContent = row.label ?? '';

            listItem.addEventListener('dragstart', (event) => this.onDragStart(event));
            listItem.addEventListener('dragover', (event) => this.onDragOver(event));
            listItem.addEventListener('dragend', () => this.onDragEnd());

            this.listTarget.appendChild(listItem);
        });
    }

    onDragStart(event) {
        this.draggedElement = event.currentTarget;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', this.draggedElement.dataset.inventoryId);
        this.draggedElement.classList.add('opacity-50');
    }

    onDragOver(event) {
        event.preventDefault();

        const target = event.currentTarget;
        if (!this.draggedElement || this.draggedElement === target) {
            return;
        }

        const rect = target.getBoundingClientRect();
        const insertAfter = event.clientY > rect.top + rect.height / 2;
        this.listTarget.insertBefore(
            this.draggedElement,
            insertAfter ? target.nextSibling : target,
        );
    }

    onDragEnd() {
        if (this.draggedElement) {
            this.draggedElement.classList.remove('opacity-50');
        }
        this.draggedElement = null;
    }

    save() {
        const topic = this.topicTarget.value;
        if (!topic) {
            return;
        }

        const inventoryIds = Array.from(this.listTarget.querySelectorAll('li'))
            .map((listItem) => Number(listItem.dataset.inventoryId));

        this.saveButtonTarget.disabled = true;

        Req.create()
            .setMethod('POST')
            .setUrl(this.saveUrlValue)
            .addToData('topic', topic)
            .addToData('inventoryIds', inventoryIds)
            .setSuccessHandler((response) => Toasthandler.showSuccessfulToast(response))
            .setErrorHandler((error) => Toasthandler.showErrorToast(error))
            .send()
            .finally(() => {
                this.saveButtonTarget.disabled = false;
            });
    }
}
