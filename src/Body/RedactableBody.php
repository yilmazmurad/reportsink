<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

/**
 * A body that contains page URLs which may carry personal data.
 */
interface RedactableBody extends ReportBody
{
    /**
     * Copy with query strings, fragments and user info removed from every URL field.
     */
    public function withRedactedUrls(): ReportBody;
}
