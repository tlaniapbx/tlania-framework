#!/usr/bin/perl -w

use English;
use warnings;

use POSIX;

die("No hay programa a ejecutar") unless @ARGV > 0;

my @l = </proc/self/fd/*>; 
foreach $s (@l) {
	if ( -e $s ) {
		my $base = substr($s, 14);
		if (!($base eq '0' || $base eq '1' || $base eq '2')) {
			#print "Se cierra descriptor $base ...\n";
			my $r = POSIX::close($base);
			#die("POSIX::close($base) - $!") unless defined($r);
		}
	}
}
POSIX::setsid();

# Ejecutar el programa directamente con su vector de argumentos: unir los argumentos
# en una sola cadena hacía que Perl la pasara a /bin/sh, de modo que cualquier ";", "$( )" o comilla
# en un argumento (los helpers los reciben de la interfaz web) se ejecutaba como comando de shell.
$ENV{'LC_MESSAGES'} = 'C';
exec { $ARGV[0] } @ARGV or die("cannot execute $ARGV[0]: $!\n");
