<div class="modal fade" id="manualMapModal" tabindex="-1" aria-labelledby="manualMapTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="manualMapTitle">Map invoice to order</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2" id="manualMapInvoice">Choose the order this Busy invoice belongs to.</p>
                <label for="manualMapSearch" class="form-label">Find an order</label>
                <input type="search" class="form-control mb-3" id="manualMapSearch" placeholder="Order number, party or product">
                <div id="manualMapOrders" class="list-group mb-3"></div>
                <div class="form-check d-none" id="manualMapMismatchWrap">
                    <input class="form-check-input" type="checkbox" id="manualMapMismatch">
                    <label class="form-check-label" for="manualMapMismatch">Party or product differs. Map this invoice anyway.</label>
                </div>
                <div class="text-danger small" id="manualMapError" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="manualMapSave" disabled>Map invoice</button>
            </div>
        </div>
    </div>
</div>
<script src="/js/busy-invoice-map.js"></script>
