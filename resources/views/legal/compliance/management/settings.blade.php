@extends('dashboard')
@section('title', 'Compliance Portal')
@section('page-title', 'Compliance Portal')
@section('page-subtitle', 'The options of Compliance Portal - the statuses a report moves through, the follow-up deadline and the categories My Compliance groups its content by.')

@section('content')
@include('legal.compliance.management.components.catalog')
@endsection
