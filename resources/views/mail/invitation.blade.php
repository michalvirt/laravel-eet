Dobrý den, {!! $name !!},

máte nový přístup do pokladny firmy {!! $companyName !!}.

Jak se přihlásit:
1. Otevřete {{ route('login') }}
2. E-mail: {!! $email !!}
3. Dočasné heslo: {!! $password !!}
4. Po přihlášení si zvolte vlastní heslo (nejméně 12 znaků).

Dočasné heslo platí {{ \App\Actions\Users\SendInvitation::VALID_HOURS }} hodin. Pokud vyprší, požádejte administrátora o novou pozvánku.
Pokud pozvánku nečekáte, e-mail smažte.
