@extends('layouts.app')

@section('title', 'Страница не найдена')

@section('content')
    <div class="mx-auto max-w-2xl">
        <h1 class="text-3xl font-bold text-slate-900 sm:text-4xl">Такой страницы нет</h1>
        <p class="mt-4 text-lg">Возможно, адрес набран с ошибкой или страница переехала. Все треки собраны на главной.</p>
        <a href="{{ route('home') }}#topics" class="mt-6 inline-block rounded-full bg-accent px-5 py-2 font-medium text-white hover:bg-accent-dark">Выбрать тему</a>
    </div>
@endsection
