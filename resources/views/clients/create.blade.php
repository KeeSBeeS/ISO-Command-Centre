@extends('layouts.app')
@section('title','Add client | ISO Admin')
@section('page_title','Add client')
@section('content')
<div class="page-head"><div><h2>Add client</h2><p>Just the company, where it is and what it does. Sites, plants and contacts come next.</p></div></div>
<form method="post" action="{{ route('clients.store') }}">@csrf @include('clients._form')</form>
@endsection
