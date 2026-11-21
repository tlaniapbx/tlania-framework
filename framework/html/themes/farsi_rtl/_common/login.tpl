<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<meta name="description" content="Tlania" />
	<title>Tlania - {$PAGE_NAME}</title>
	<link rel="icon" href="{$WEBPATH}favicon.ico">
	<link rel="stylesheet" href="{$WEBPATH}themes/{$THEMENAME}/css/bootstrap.css">
	<link rel="stylesheet" href="{$WEBPATH}themes/{$THEMENAME}/css/tlania-shell.css">
	<link rel="stylesheet" href="{$WEBPATH}themes/{$THEMENAME}/css/tlania-farsi.css">
	<link rel="stylesheet" href="{$WEBPATH}themes/{$THEMENAME}/css/rtl.css">
	{$HEADER_LIBS_JQUERY}
</head>
<body class="page-body login-page">

<div class="login-container">
	<div class="login-header">
		<img src="{$WEBPATH}themes/{$THEMENAME}/images/tlania/tlania-wordmark-light.svg" width="240" height="60" alt="Tlania" />
		<p class="description"></p>
	</div>

	<div class="login-form">
{if !empty({$LOGIN_INCORRECT})}
		<div class="form-login-error" role="alert">{$LOGIN_INCORRECT}</div>
{/if}
		<form method="post">
			<div class="form-group">
				<div class="input-group">
					<div class="input-group-addon"><i class="entypo-user"></i></div>
					<input type="text" class="form-control" name="input_user" id="input_user" placeholder="{$USERNAME}" autocomplete="username" autofocus />
				</div>
			</div>
			<div class="form-group">
				<div class="input-group">
					<div class="input-group-addon"><i class="entypo-key"></i></div>
					<input type="password" class="form-control" name="input_pass" placeholder="{$PASSWORD}" autocomplete="current-password" />
				</div>
			</div>
			<div class="form-group">
				<button type="submit" class="btn btn-primary btn-block btn-login" name="submit_login">
					<i class="entypo-login"></i>
					{$SUBMIT}
				</button>
			</div>
		</form>

		<div class="login-bottom-links">
			<a href="{$PRODUCT_URL}" target="_blank" rel="noopener">Tlania</a> {$TLANIA_LICENSED} <a href="http://www.opensource.org/licenses/gpl-license.php" target="_blank" rel="noopener">GPL</a>. 2006 - {$currentyear}.
		</div>
	</div>
</div>

</body>
</html>
