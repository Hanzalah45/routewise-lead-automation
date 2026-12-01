@extends('errors.layout')
@section('code', '429')
@section('title', __('Too many requests'))
@section('message', 'There were too many requests in a short time. Wait about a minute, then try again.')
