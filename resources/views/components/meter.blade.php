@props(['for' => 'password', 'profile' => 'default'])
@php($policy = \G1FEF\PasswordPolicy\PasswordPolicy::profile($profile))
<div {{ $attributes }} data-password-meter="{{ $for }}" data-min="{{ $policy['min'] }}"
     data-max="{{ $policy['max'] }}" data-score="{{ $policy['score'] }}">
    <meter min="0" max="5" low="3" high="4" optimum="5" value="0" aria-label="Password strength"></meter>
    <span role="status" aria-live="polite">{{ $policy['min'] }}–{{ $policy['max'] }} characters</span>
</div>
@once
    <script defer src="{{ asset('vendor/password-policy/zxcvbn.js') }}"></script>
    <script defer src="{{ asset('vendor/password-policy/meter.js') }}"></script>
@endonce
