<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog {{ $dialogClass ?? 'modal-lg modal-simple modal-dialog-centered' }}">
        <div class="modal-content p-3 p-md-4">
            <div class="modal-body">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                {{ $slot }}
            </div>
        </div>
    </div>
</div>
