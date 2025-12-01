@extends('layouts.auth')

@section('title', 'Forgot Password')

@section('content')
    <div class="mb-6">
        <h2 class="text-2xl font-semibold text-zinc-900 dark:text-white">Forgot your password?</h2>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
            No problem. Just let us know your email address and we will email you a password reset link.
        </p>
    </div>

    @if (session('status'))
        <div class="mb-4 p-4 text-sm text-green-800 rounded-lg bg-green-50 dark:bg-green-900 dark:text-green-200"
            role="alert">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <!-- Email Address -->
        <div class="mb-6">
            <label for="email" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                Email address
            </label>
            <input type="email" name="email" id="email" value="{{ old('email') }}" required autofocus
                class="py-3 px-4 block w-full @error('email') border-red-500 @else border border-zinc-300 dark:border-zinc-600 @enderror rounded-lg text-sm  disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
            @error('email')
                <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
            @enderror
        </div>

        <!-- Submit Button -->
        <button type="submit"
            class="w-full py-3 px-4 inline-flex justify-center items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600 focus:outline-none focus:bg-primary-600 disabled:opacity-50 disabled:pointer-events-none">
            Email Password Reset Link
        </button>

        <div class="mt-4 text-center">
            <a href="{{ route('login') }}"
                class="text-sm text-primary-500 hover:text-primary-400 dark:text-primary-300 dark:hover:text-primary-200">
                Back to login
            </a>
        </div>
    </form>
@endsection
