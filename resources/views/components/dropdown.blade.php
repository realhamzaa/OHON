@props(['profile' => false])
<details {{ $attributes->class(['toolbar-dropdown', 'profile-dropdown' => $profile]) }} data-dropdown>
    <summary class="dropdown-trigger">{{ $trigger }} <span aria-hidden="true" class="dropdown-caret">▾</span></summary>
    <div class="dropdown-menu">{{ $slot }}</div>
</details>
