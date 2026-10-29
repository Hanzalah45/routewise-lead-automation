{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach($paths as [$path, $priority])
    <url><loc>{{ $base }}{{ $path === '/' ? '/' : $path }}</loc>@if(str_starts_with($path, '/resources/') && isset($modified[substr($path, 11)]))<lastmod>{{ $modified[substr($path, 11)] }}</lastmod>@endif<priority>{{ $priority }}</priority></url>
@endforeach
</urlset>
