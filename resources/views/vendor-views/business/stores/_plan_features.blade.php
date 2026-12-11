{{-- A plan's features: 41px rows, a hairline between, a tick in a 16px circle ahead of each. --}}
<ul class="plan__features">
    @foreach($features as $feature)
        <li>
            <span>
                <svg viewBox="0 0 10 10" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M1.4 5.2l2.4 2.4L8.6 2.8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>
            {{ $feature }}
        </li>
    @endforeach
</ul>
