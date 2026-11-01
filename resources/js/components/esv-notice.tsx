// Crossway requires this on every screen that shows ESV text (§4.3).
export function EsvNotice() {
    return (
        <footer className="border-t pt-4 text-xs text-muted-foreground">
            Scripture quotations are from the ESV® Bible (The Holy Bible,
            English Standard Version®), © 2001 by Crossway, a publishing
            ministry of Good News Publishers. Used by permission. All rights
            reserved.{' '}
            <a
                href="https://www.esv.org"
                target="_blank"
                rel="noreferrer"
                className="underline underline-offset-4"
            >
                www.esv.org
            </a>
        </footer>
    );
}
