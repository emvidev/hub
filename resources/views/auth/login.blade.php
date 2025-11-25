@extends('layouts.auth')

@section('title', 'Login')

@section('content')
    <div class="mb-6">
        <h2 class="text-2xl font-semibold text-zinc-900 dark:text-white">Sign in to your account</h2>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
            Don't have an account?
            <a href="{{ route('register') }}"
                class="font-medium text-blue-600 hover:text-blue-500 dark:text-blue-400 dark:hover:text-blue-300">
                Sign up
            </a>
        </p>
    </div>

    @if (session('status'))
        <div class="mb-4 p-4 text-sm text-green-800 rounded-lg bg-green-50 dark:bg-green-900 dark:text-green-200"
            role="alert">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div class="mb-4">
            <label for="email" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                Email address
            </label>
            <input type="email" name="email" id="email" value="{{ old('email') }}" required autofocus
                autocomplete="username"
                class="py-3 px-4 block w-full @error('email') border-red-500 @else border-zinc-200 dark:border-zinc-700 @enderror rounded-lg text-sm focus:border-blue-500 focus:ring-blue-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
            @error('email')
                <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
            @enderror
        </div>

        <!-- Password -->
        <div class="mb-4">
            <div class="flex justify-between items-center mb-2">
                <label for="password" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                    Password
                </label>
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}"
                        class="text-sm text-blue-600 hover:text-blue-500 dark:text-blue-400 dark:hover:text-blue-300">
                        Forgot password?
                    </a>
                @endif
            </div>
            <input type="password" name="password" id="password" required autocomplete="current-password"
                class="py-3 px-4 block w-full @error('password') border-red-500 @else border-zinc-200 dark:border-zinc-700 @enderror rounded-lg text-sm focus:border-blue-500 focus:ring-blue-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
            @error('password')
                <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
            @enderror
        </div>

        <!-- Remember Me -->
        <div class="flex items-center mb-6">
            <input type="checkbox" name="remember" id="remember"
                class="shrink-0 mt-0.5 border-zinc-200 rounded text-blue-600 focus:ring-blue-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:checked:bg-blue-500 dark:checked:border-blue-500 dark:focus:ring-offset-zinc-800">
            <label for="remember" class="text-sm text-zinc-700 ms-3 dark:text-zinc-400">Remember me</label>
        </div>

        <!-- Submit Button -->
        <button type="submit"
            class="w-full py-3 px-4 inline-flex justify-center items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-blue-600 text-white hover:bg-blue-700 focus:outline-none focus:bg-blue-700 disabled:opacity-50 disabled:pointer-events-none">
            Sign in
        </button>
    </form>
@endsection
