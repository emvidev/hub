@extends('layouts.auth')

@section('title', 'Register')

@section('content')
    <div class="mb-6">
        <h2 class="text-2xl font-semibold text-zinc-900 dark:text-white">Create your account</h2>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
            Already have an account?
            <a href="{{ route('login') }}"
                class="font-medium text-primary-500 hover:text-primary-400 dark:text-primary-300 dark:hover:text-primary-200">
                Sign in
            </a>
        </p>
    </div>

    <form method="POST" action="{{ route('register') }}">
        @csrf

        <!-- Name -->
        <div class="mb-4">
            <label for="name" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                Name
            </label>
            <input type="text" name="name" id="name" value="{{ old('name') }}" required autofocus
                autocomplete="name"
                class="py-3 px-4 block w-full @error('name') border-red-500 @else border border-zinc-300 dark:border-zinc-600 @enderror rounded-lg text-sm  disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
            @error('name')
                <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
            @enderror
        </div>

        <!-- Email Address -->
        <div class="mb-4">
            <label for="email" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                Email address
            </label>
            <input type="email" name="email" id="email" value="{{ old('email') }}" required autocomplete="username"
                class="py-3 px-4 block w-full @error('email') border-red-500 @else border border-zinc-300 dark:border-zinc-600 @enderror rounded-lg text-sm  disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
            @error('email')
                <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
            @enderror
        </div>

        <!-- Password -->
        <div class="mb-4">
            <label for="password" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                Password
            </label>
            <input type="password" name="password" id="password" required autocomplete="new-password"
                class="py-3 px-4 block w-full @error('password') border-red-500 @else border border-zinc-300 dark:border-zinc-600 @enderror rounded-lg text-sm  disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
            @error('password')
                <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
            @enderror
        </div>

        <!-- Confirm Password -->
        <div class="mb-6">
            <label for="password_confirmation" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                Confirm Password
            </label>
            <input type="password" name="password_confirmation" id="password_confirmation" required
                autocomplete="new-password"
                class="py-3 px-4 block w-full border border-zinc-300 dark:border-zinc-600 rounded-lg text-sm  disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
        </div>

        <!-- Submit Button -->
        <button type="submit"
            class="w-full py-3 px-4 inline-flex justify-center items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600 focus:outline-none focus:bg-primary-600 disabled:opacity-50 disabled:pointer-events-none">
            Create account
        </button>
    </form>
@endsection
