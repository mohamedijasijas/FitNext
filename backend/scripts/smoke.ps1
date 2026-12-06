param([string]$BaseUrl = 'http://localhost:8000')
$ErrorActionPreference = 'Stop'
$BaseUrl = $BaseUrl.TrimEnd('/')
$id = [guid]::NewGuid().ToString('N').Substring(0, 12)
$email = "smoke-$id@example.com"
$password = "SmokePass123-$id"
$headers = @{ Accept = 'application/json' }

function Send-Json([string]$Method, [string]$Path, $Body) {
    $options = @{ Uri = "$BaseUrl/api/v1/$Path"; Method = $Method; Headers = $headers; ContentType = 'application/json' }
    if ($null -ne $Body) { $options.Body = ($Body | ConvertTo-Json -Depth 8) }
    Invoke-RestMethod @options
}

# Creates one disposable smoke-test account and gym in the development database.
$null = Send-Json 'GET' 'health' $null
$null = Send-Json 'POST' 'auth/register' @{ name = 'Smoke Owner'; email = $email; password = $password; password_confirmation = $password }
$auth = Send-Json 'POST' 'auth/token' @{ email = $email; password = $password; device_name = 'smoke-test' }
$headers.Authorization = "Bearer $($auth.data.access_token)"
$gym = Send-Json 'POST' 'gyms' @{ name = 'Smoke Gym'; slug = "smoke-$id"; timezone = 'Asia/Colombo'; country_code = 'LK' }
$context = Send-Json 'GET' "gyms/$($gym.data.id)/context" $null
if ($context.data.roles -notcontains 'owner') { throw 'Owner membership missing.' }
if (-not $context.data.permissions.'gym.update') { throw 'Owner permission missing.' }
$null = Send-Json 'PATCH' "gyms/$($gym.data.id)" @{ name = 'Smoke Gym Updated' }
$null = Send-Json 'GET' 'me' $null

# Verify real session cookies and CSRF protection, not just bearer authentication.
$browser = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$browserHeaders = @{ Accept = 'application/json'; Origin = 'http://localhost:5173'; Referer = 'http://localhost:5173/' }
$null = Invoke-RestMethod -Uri "$BaseUrl/sanctum/csrf-cookie" -WebSession $browser -Headers $browserHeaders
$csrf = $browser.Cookies.GetCookies([uri]$BaseUrl) | Where-Object { $_.Name -eq 'XSRF-TOKEN' } | Select-Object -First 1
if (-not $csrf) { throw 'CSRF cookie missing.' }
$browserHeaders['X-XSRF-TOKEN'] = [uri]::UnescapeDataString($csrf.Value)
$null = Invoke-RestMethod -Uri "$BaseUrl/api/v1/auth/login" -Method POST -WebSession $browser -Headers $browserHeaders -ContentType 'application/json' -Body (@{ email = $email; password = $password } | ConvertTo-Json)
$sessionUser = Invoke-RestMethod -Uri "$BaseUrl/api/v1/me" -WebSession $browser -Headers $browserHeaders
if ($sessionUser.data.user.email -ne $email) { throw 'Browser session authentication failed.' }

$null = Send-Json 'POST' 'auth/logout-all' @{}
try {
    $null = Invoke-RestMethod -Uri "$BaseUrl/api/v1/me" -WebSession $browser -Headers $browserHeaders
    throw 'Old browser session still works after logout-all.'
} catch {
    if (-not $_.Exception.Response -or [int]$_.Exception.Response.StatusCode -ne 401) { throw }
}
Write-Host "HTTP smoke checks passed. Created development gym ID: $($gym.data.id)."
