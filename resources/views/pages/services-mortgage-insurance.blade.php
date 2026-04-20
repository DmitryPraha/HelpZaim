@extends('layouts.app')

@section('title', $page['meta']['title'])
@section('description', $page['meta']['description'])
@section('canonical', $page['meta']['canonical'])

@section('content')
    @include('partials.public-service-page', ['page' => $page, 'serviceOptions' => $serviceOptions])
@endsection
