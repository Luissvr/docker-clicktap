{{-- Formulario en línea para agregar o editar un local del cliente abierto. --}}
<form wire:submit="saveLocal" class="ct-client-form is-local" aria-label="{{ $isNew ? 'Agregar local' : 'Editar local' }}">
    <label class="is-wide">
        <span>Nombre del local</span>
        <input type="text" wire:model="localForm.nombre_interno" maxlength="255" required autocomplete="off" placeholder="Sucursal o nombre del local" x-init="$el.focus()">
        @error('localForm.nombre_interno') <em role="alert">{{ $message }}</em> @enderror
    </label>
    <label class="is-wide">
        <span>Dirección</span>
        <input type="text" wire:model="localForm.direccion_operativa" maxlength="255" autocomplete="off" placeholder="Calle, número y comuna">
        @error('localForm.direccion_operativa') <em role="alert">{{ $message }}</em> @enderror
    </label>
    <label class="is-wide">
        <span>Notas internas</span>
        <textarea wire:model="localForm.notas_internas" rows="2" maxlength="5000"></textarea>
    </label>
    <div class="ct-client-form-actions">
        <button type="submit" wire:loading.attr="disabled" wire:target="saveLocal" class="ct-detail-btn ct-detail-btn-primary">{{ $isNew ? 'Agregar local' : 'Guardar local' }}</button>
        <button type="button" wire:click="cancelEdit" class="ct-detail-btn ct-detail-btn-quiet">Cancelar</button>
    </div>
</form>
