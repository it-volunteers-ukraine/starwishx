# User accounts: activation and cleanup

Guide for administrators. Covers `inc/users` (UsersCore, UserStateService, UserCleanupService) as of 2026-12-23.

## English

A new account cannot log in until its owner confirms their email address. Subscriber accounts that sign up on the site and stay unconfirmed for 2 days are deleted automatically.

### How it works

1. Someone registers on the site. The account is created as **not activated**.
2. They receive an email with a link and set a password through it. That proves the address is theirs, and the account becomes **activated**.
3. Until then, login is refused with "Please activate your account via the link sent to your email". This applies to every role.
4. Once a day the site deletes Subscriber accounts that registered on the site and are still not activated after 2 days, up to 50 per run. Any remaining accounts are deleted in the next runs.

These accounts are never deleted automatically:

- accounts an administrator created in wp-admin (or a developer created from the command line);
- any role above Subscriber: Contributor, Editor, Administrator;
- older accounts created before activation was introduced.

### The profile fields

Open **Users → Edit user**. By default only Administrators can open the Users screen; Editors cannot. Subscriber and Contributor profiles show two fields:

- **Is Activated**: on means the person can log in. Off means login is refused and, for a Subscriber who signed up on the site, the account is deleted at the next daily run.
- **Account Moderation Status**: not enforced yet. Changing it has no effect for now, whatever its help text says.

### What to do

| Situation | What to do |
| --- | --- |
| The person never got the email, or the link expired | Ask them to use "Forgot password" on the login form: setting a new password also activates the account. Or switch **Is Activated** on yourself. |
| You want to keep an unconfirmed account | Switch **Is Activated** on and save. |
| You create an account in wp-admin | It is never deleted automatically. It becomes active when the person sets a password through the new-user email, or when you switch **Is Activated** on. |
| An account looks like a bot | Do nothing: if it stays unconfirmed, it is deleted after 2 days. You can also delete it by hand. |

### Be careful

- **Deletion is permanent.** The account, its favorites and its notifications are removed, and there is no undo. The site log keeps only the account number, not the email or username.
- **Switching Is Activated off** on a Subscriber who signed up on the site and registered more than 2 days ago gets the account deleted at the next daily run.

## Українською

Новий акаунт не може увійти, доки власник не підтвердить свою електронну адресу. Акаунти підписників (Subscriber), зареєстровані на сайті й не підтверджені протягом 2 днів, видаляються автоматично.

### Як це працює

1. Людина реєструється на сайті. Акаунт створюється **неактивованим**.
2. Вона отримує лист із посиланням і встановлює за ним пароль. Це доводить, що адреса належить їй, і акаунт стає **активованим**.
3. До цього вхід відхиляється з повідомленням про необхідність активації за посиланням із листа. Це стосується всіх ролей.
4. Раз на добу сайт видаляє акаунти підписників, зареєстровані на сайті, які і через 2 дні лишаються неактивованими, до 50 за раз. Решта видаляється під час наступних запусків.

Автоматично ніколи не видаляються:

- акаунти, створені адміністратором у wp-admin (або розробником із командного рядка);
- будь-яка роль, вища за Subscriber: Contributor, Editor, Administrator;
- старі акаунти, створені до запровадження активації.

### Поля профілю

Відкрийте **Користувачі → Редагувати**. За замовчуванням екран користувачів доступний лише адміністраторам, редактори (Editor) його не бачать. У профілях Subscriber і Contributor є два поля:

- **Is Activated**: увімкнено — людина може увійти. Вимкнено — вхід відхиляється, а акаунт підписника, зареєстрований на сайті, буде видалено під час наступного щоденного запуску.
- **Account Moderation Status**: ще не працює. Зміна цього поля поки ні на що не впливає, що б не писало в підказці.

### Що робити

| Ситуація | Що робити |
| --- | --- |
| Людина не отримала листа або посилання застаріло | Попросіть скористатися «Забули пароль?» у формі входу: новий пароль також активує акаунт. Або самостійно увімкніть **Is Activated**. |
| Потрібно зберегти непідтверджений акаунт | Увімкніть **Is Activated** і збережіть. |
| Ви створюєте акаунт у wp-admin | Його ніколи не буде видалено автоматично. Він стане активним, коли людина встановить пароль за посиланням із листа про новий акаунт, або коли ви увімкнете **Is Activated**. |
| Акаунт схожий на бота | Нічого не робіть: якщо його не підтвердять, через 2 дні він видалиться сам. Можна також видалити його вручну. |

### Зверніть увагу

- **Видалення остаточне.** Акаунт, його обране та сповіщення видаляються без можливості відновити. У журналі сайту залишається лише номер акаунта, без електронної адреси чи логіна.
- **Якщо вимкнути Is Activated** у підписника, який зареєструвався на сайті понад 2 дні тому, його акаунт буде видалено під час наступного щоденного запуску.
