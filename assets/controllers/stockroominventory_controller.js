import {Controller} from '@hotwired/stimulus';
import Req from "Req";
import Toasthandler from "Toasthandler";

/* stimulusFetch: 'lazy' */
export default class extends Controller {

    static targets = ['saveButton'];

    static values = {
        saveUrl: String,
    };

    save() {
        const rows = Array.from(this.element.querySelectorAll('.stockroom-inventory-item'));
        const updates = rows.map((row) => {
            const checked = row.querySelector('input[type="radio"]:checked');

            return {
                inventoryId: Number(row.dataset.inventoryId),
                status: checked?.value ?? '?',
            };
        });

        this.saveButtonTarget.disabled = true;

        Req.create()
            .setMethod('POST')
            .setUrl(this.saveUrlValue)
            .addToData('updates', updates)
            .setSuccessHandler((response) => {
                this.removeDecidedRows(response.remainingInventoryIds ?? []);
                Toasthandler.showSuccessfulToast(response);
            })
            .setErrorHandler((error) => Toasthandler.showErrorToast(error))
            .send()
            .finally(() => {
                this.saveButtonTarget.disabled = false;
            });
    }

    removeDecidedRows(remainingInventoryIds) {
        const remaining = new Set(remainingInventoryIds.map(Number));

        Array.from(this.element.querySelectorAll('.stockroom-inventory-item'))
            .forEach((row) => {
                if (!remaining.has(Number(row.dataset.inventoryId))) {
                    row.remove();
                }
            });

        this.updatePlacementSeparators();
    }

    updatePlacementSeparators() {
        const rows = Array.from(this.element.querySelectorAll('.stockroom-inventory-item'));
        let previousPlacement = null;

        rows.forEach((row, index) => {
            const placement = row.dataset.placement ?? '';
            const shouldSeparate = index > 0 && placement !== previousPlacement;

            row.classList.toggle('stockroom-placement-separator', shouldSeparate);
            row.classList.toggle('mt-3', shouldSeparate);
            previousPlacement = placement;
        });
    }
}
