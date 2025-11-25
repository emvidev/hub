@extends('layouts.auth')

@section('title', 'Reset Password')

@section('content')
    <div class="mb-6">
        <h2 class="text-2xl font-semibold text-zinc-900 dark:text-white">Reset your password</h2>
    </div>

    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <!-- Email Address -->
        <div class="mb-4">
            <label for="email" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                Email address
            </label>
            <input type="email" name="email" id="email" value="{{ old('email', $request->email) }}" required
                autofocus autocomplete="username"
                class="py-3 px-4 block w-full @error('email') border-red-500 @else border-zinc-200 dark:border-zinc-700 @enderror rounded-lg text-sm focus:border-blue-500 focus:ring-blue-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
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
                class="py-3 px-4 block w-full @error('password') border-red-500 @else border-zinc-200 dark:border-zinc-700 @enderror rounded-lg text-sm focus:border-blue-500 focus:ring-blue-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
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
                class="py-3 px-4 block w-full border-zinc-200 dark:border-zinc-700 rounded-lg text-sm focus:border-blue-500 focus:ring-blue-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-900 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
        </div>

        <!-- Submit Button -->
        <button type="submit"
            class="w-full py-3 px-4 inline-flex justify-center items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-blue-600 text-white hover:bg-blue-700 focus:outline-none focus:bg-blue-700 disabled:opacity-50 disabled:pointer-events-none">
            Reset Password
        </button>
    </form>
@endsection
