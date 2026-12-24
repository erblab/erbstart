{{-- Who is logged in, at the top of the user's menu. --}}
<p class="who"><strong>{{ $user->name }}</strong><span>{{ $user->username }} · {{ $user->role->getLabel() }}</span><span>{{ 'erbstart '.\App\Support\Version::current() }}</span></p>
