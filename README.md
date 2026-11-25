# Sales Intelligence System

## Development server

Run the application through the front controller so route resolution also works:

```powershell
php -S 127.0.0.1:8000 -t public public/index.php
```

The public directory is the web root. Apache installations can use `public/.htaccess`
to rewrite non-file requests to `public/index.php`.
