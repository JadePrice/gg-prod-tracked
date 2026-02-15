<div class="container">
    <header>
        <h1>Snailwind Pro+: Dane County Workforce</h1>
        <p>Who works for your county government?</p>

        <div class="total-counter" aria-label="Total budgeted positions">
            <span>Total Positions:</span>
            <span id="total-positions">0</span>
        </div>

        <div class="sort-controls" role="group" aria-label="Sort Options">
            <button id="sort-size" class="active" aria-pressed="true">Sort by Size</button>
            <button id="sort-alpha" aria-pressed="false">Sort A-Z</button>
        </div>

        <label for="search" class="screen-reader-text">Search agencies</label>
        <input type="search" id="search" placeholder="Search agencies..." aria-label="Search agencies">
    </header>

    <main>
        <section id="dashboard" class="grid grid-cols-3" role="list" aria-label="County Agencies Workforce Cards"></section>
        <section id="detail-panel" class="detail-panel" aria-live="polite"></section>

        <h2>Workforce by Category</h2>
        <section id="category-breakdown" class="grid grid-cols-3" aria-label="Workforce by Category"></section>
    </main>
</div>
