{{-- resources/views/components/text-input-number.blade.php --}}
{{--
    Input numerik dengan auto-format 999.999.999 (pemisah ribuan titik — format Indonesia, 2026-12-02).
    Pakai wire:model seperti biasa — komponen otomatis handle konversi.

    Pemakaian:
      <x-text-input-number
          wire:model="basicSalary"
          :disabled="$isFormLocked"
          :error="$errors->has('basicSalary')"
          x-ref="inputBasicSalary"
          x-on:keydown.enter.prevent="$refs.inputRsAdmin?.focus()" />

    Catatan:
      - Nilai yang dikirim ke PHP selalu integer bersih (tanpa titik ribuan)
      - wire:model.live TIDAK dipakai — sync dilakukan via $wire.set() saat blur
      - Initial value diambil otomatis dari $modelValue
--}}

@props([
    'disabled' => false,
    'error' => false,
    'extraBlur' => null,
])

@php
    // Ambil nama model dari wire:model (bisa 'basicSalary' atau 'data.nested.field')
    $wireModel = $attributes->whereStartsWith('wire:model')->first();

    // Ambil nilai awal dari komponen parent via $__livewire jika tersedia
    // Fallback ke value attribute jika ada
    $modelValue = null;
    if ($wireModel && isset($__livewire)) {
        try {
            $modelValue = data_get($__livewire, $wireModel);
        } catch (\Throwable) {
        }
    }
    $modelValue ??= $attributes->get('value');

    $initialValue = $modelValue ? number_format((int) $modelValue, 0, ',', '.') : '';

    // Strip wire:model dan value dari attributes — kita handle sendiri
    $attrs = $attributes->whereDoesntStartWith('wire:model')->whereDoesntStartWith('value');

    // Samakan dengan <x-text-input>. v2: fokus ring brand + angka pakai .input-num (mono renggang, tabular).
    // Border & focus-ring dipisah dari $baseClass supaya saat error tidak bentrok
    // dgn border-gray (border-gray-300 ada SETELAH border-error di CSS build → gray menang).
    $baseClass = 'bg-gray-50 text-gray-900 dark:bg-gray-900 dark:text-gray-100
        rounded-lg shadow-sm disabled:opacity-90 disabled:bg-gray-100 disabled:cursor-not-allowed w-full input-num text-right';
    $normalClass = 'border-gray-300 dark:border-gray-700
        focus:border-brand-green focus:ring-brand-green/40
        dark:focus:border-brand-lime dark:focus:ring-brand-lime/40';
    $errorClass = 'border-error focus:border-error focus:ring-error/40
        dark:border-error dark:focus:border-error dark:focus:ring-error/40';
@endphp

<input @disabled($disabled) value="{{ $initialValue }}" inputmode="numeric"
    @if ($wireModel) x-init="$wire.$watch('{{ $wireModel }}', (val) => {
            if (document.activeElement === $el) return;
            let raw = parseInt(val) || 0;
            $el.value = raw > 0 ? new Intl.NumberFormat('id-ID').format(raw) : '';
        })" @endif
    x-on:focus="$el.value = $el.value.replace(/\D/g, '')"
    x-on:input="$el.value = $el.value.replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')"
    x-on:blur="
        let raw = parseInt($el.value.replace(/\D/g, '')) || 0;
        @if ($wireModel) $wire.set('{{ $wireModel }}', raw); @endif
        @if ($extraBlur) {!! $extraBlur !!}; @endif
        $el.value = raw > 0 ? new Intl.NumberFormat('id-ID').format(raw) : '';
    "
    {{ $attrs->merge([
        'class' => $error ? "$baseClass $errorClass" : "$baseClass $normalClass",
    ]) }}>
