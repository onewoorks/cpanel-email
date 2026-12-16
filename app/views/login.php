<div class="login-card card">
    <h1>Log masuk</h1>
    <p class="muted">Portal pengurusan email untuk HR.</p>
    <form method="post" action="?r=login" class="stack">
        <?= Csrf::field() ?>
        <label>Email
            <input type="email" name="email" required autocomplete="username" autofocus>
        </label>
        <label>Kata laluan
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button class="btn btn-primary">Log masuk</button>
    </form>
</div>
