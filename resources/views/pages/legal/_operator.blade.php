{{-- Значение реквизита оператора или заметная пометка, если его забыли заполнить. --}}
@if (filled(config("legal.{$field}")))
    {{ config("legal.{$field}") }}
@else
    <mark class="bg-amber-200 px-1">{{ $field === 'operator' ? 'оператор не указан' : ($field === 'inn' ? 'ИНН не указан' : 'почта не указана') }}</mark>
@endif
