<?php
/**
 * HTML wrapper for all JD Donations emails.
 * Override: yourtheme/jd-donations/emails/wrapper.php
 *
 * @package JDDonations
 * @var array $vars { @type string $subject Plain text. @type string $content Safe HTML (already escaped). }
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $vars['subject'] ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f5f7;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;padding:24px 0;">
		<tr>
			<td align="center">
				<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;">
					<tr>
						<td style="padding:24px 32px;border-bottom:1px solid #e5e7eb;font:600 18px/1.4 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#111827;">
							<?php echo esc_html( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>
						</td>
					</tr>
					<tr>
						<td style="padding:24px 32px;font:15px/1.6 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#374151;">
							<?php echo $vars['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped tag values by Tags::replace(). ?>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
