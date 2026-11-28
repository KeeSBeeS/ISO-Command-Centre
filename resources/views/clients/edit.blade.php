@extends('layouts.app')
@section('title','Edit '.$customer->company_name.' | ISO Admin')
@section('page_title','Edit client')
@section('content')
<div class="page-head"><div><h2>Edit {{ $customer->company_name }}</h2><p>Every change is recorded in the client's history.</p></div></div>
<form method="post" action="{{ route('clients.update', $customer) }}">@csrf @method('PUT') @include('clients._form')</form>
@endsection
