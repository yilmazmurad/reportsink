<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink;

/**
 * Wire format a report arrived in.
 */
enum ReportFormat: string
{
    /** W3C Reporting API: "application/reports+json" array (also used by legacy Report-To / NEL). */
    case ReportingApi = 'reporting-api';

    /** CSP Level 2 "report-uri": "application/csp-report" object with a "csp-report" member. */
    case LegacyCsp = 'csp-report';
}
