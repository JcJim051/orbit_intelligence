@if (auth()->user()?->active && auth()->user()?->isAdmin())
    <livewire:bancos.horario-recepcion :key="'bank-receiving-schedule'" />
@endif
